<?php

namespace App\Services\Accounting;

use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientInvoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VendorBill;
use ArrayObject;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AccountingService
{
    protected const COA_CACHE_BINDING = 'accounting.coa_cache';

    /**
     * Fallback in-memory COA cache when no Laravel Container instance is active.
     *
     * @var array<string, array<string, string>>|null
     */
    protected static ?array $coaCache = null;

    /**
     * Dapatkan ID Bagan Akun (COA) berdasarkan kodenya.
     * Cache terisolasi per container aplikasi (per request / per test) dan koneksi PDO
     * agar tidak pernah menyajikan UUID basi lintas RefreshDatabase maupun mutasi COA.
     */
    public static function getCoaId(string $code): ?string
    {
        $cacheKey = self::resolveConnectionCacheKey();
        $container = Container::getInstance();

        if ($container !== null) {
            $container->scopedIf(self::COA_CACHE_BINDING, static fn (): ArrayObject => new ArrayObject());

            /** @var ArrayObject<string, array<string, string>> $store */
            $store = $container->make(self::COA_CACHE_BINDING);

            if (! $store->offsetExists($cacheKey)) {
                $store->offsetSet($cacheKey, ChartOfAccount::pluck('id', 'code')->toArray());
            }

            $map = $store->offsetGet($cacheKey);

            return $map[$code] ?? null;
        }

        if (self::$coaCache === null || ! array_key_exists($cacheKey, self::$coaCache)) {
            self::$coaCache[$cacheKey] = ChartOfAccount::pluck('id', 'code')->toArray();
        }

        return self::$coaCache[$cacheKey][$code] ?? null;
    }

    /**
     * Kosongkan cache Bagan Akun (COA) pada container aktif maupun fallback statis.
     */
    public static function flushCoaCache(): void
    {
        self::$coaCache = null;

        $container = Container::getInstance();
        if ($container !== null && $container->resolved(self::COA_CACHE_BINDING)) {
            /** @var ArrayObject<string, array<string, string>> $store */
            $store = $container->make(self::COA_CACHE_BINDING);
            $store->exchangeArray([]);
        }
    }

    protected static function resolveConnectionCacheKey(): string
    {
        $connection = ChartOfAccount::resolveConnection();
        $name = method_exists($connection, 'getName') ? ($connection->getName() ?? 'default') : 'default';
        $database = method_exists($connection, 'getDatabaseName') ? (string) $connection->getDatabaseName() : '';
        $pdoId = 'none';

        if (method_exists($connection, 'getPdo')) {
            $pdo = $connection->getPdo();
            if (is_object($pdo)) {
                $pdoId = (string) spl_object_id($pdo);
            }
        }

        return "{$name}:{$database}:{$pdoId}";
    }

    /**
     * Dapatkan Akun COA yang berelasi dengan Rekening Kas/Bank
     */
    public static function getCoaForCashBank(?CashBankAccount $account): ?string
    {
        if (!$account) {
            return self::getCoaId('1-1130'); // Default BCA
        }

        if (!empty($account->coa_account_id)) {
            return $account->coa_account_id;
        }

        $bankLower = strtolower($account->bank . ' ' . $account->name);
        if (str_contains($bankLower, 'mandiri')) {
            return self::getCoaId('1-1120');
        } elseif (str_contains($bankLower, 'kas') || str_contains($bankLower, 'tunai') || str_contains($bankLower, 'kecil')) {
            return self::getCoaId('1-1110');
        }

        return self::getCoaId('1-1130'); // Default Bank BCA
    }

    /**
     * Helper untuk membuat JournalEntry dan JournalLines secara berimbang (Atomic)
     * Memastikan Debit == Credit
     */
    public static function createBalancedEntry(
        string $sourceType,
        string $sourceId,
        string $entryDate,
        string $memo,
        array $lines,
        ?string $postedById = null
    ): ?JournalEntry {
        // Cek apakah tanggal transaksi berada di periode akuntansi yang telah dikunci
        if (\App\Models\AccountingPeriod::isDateLocked($entryDate)) {
            throw new \DomainException(
                "Posting Jurnal ditolak: Tanggal transaksi [{$entryDate}] berada pada periode buku akuntansi yang telah DIKUNCI / DITUTUP."
            );
        }

        $nonZeroLines = array_values(array_filter(
            $lines,
            static fn ($l) => ((float) ($l['debit'] ?? 0)) > 0 || ((float) ($l['credit'] ?? 0)) > 0
        ));

        if (empty($nonZeroLines)) {
            return null;
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($nonZeroLines as $line) {
            $totalDebit += (float) ($line['debit'] ?? 0);
            $totalCredit += (float) ($line['credit'] ?? 0);
        }

        // Toleransi selisih pembulatan desimal sen
        if (abs($totalDebit - $totalCredit) > 0.05) {
            throw new \InvalidArgumentException(
                "Jurnal Akuntansi tidak seimbang! Total Debit (Rp " . number_format($totalDebit, 2) . 
                ") != Total Kredit (Rp " . number_format($totalCredit, 2) . ")"
            );
        }

        return DB::transaction(function () use ($sourceType, $sourceId, $entryDate, $memo, $nonZeroLines, $postedById) {
            // Cek idempotency di dalam transaksi dengan row lock untuk mencegah double-posting race condition
            $existing = JournalEntry::where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $entry = JournalEntry::create([
                'id' => (string) Str::uuid(),
                'entry_date' => $entryDate,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'memo' => $memo,
                'posted_by_id' => $postedById ?? auth()->id(),
            ]);

            foreach ($nonZeroLines as $line) {
                JournalLine::create([
                    'id' => (string) Str::uuid(),
                    'entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'debit' => (float) ($line['debit'] ?? 0),
                    'credit' => (float) ($line['credit'] ?? 0),
                ]);
            }

            return $entry;
        });
    }

    /**
     * 1. AUTO-JOURNAL: Penerbitan Invoice Klien (Billing Forwarding & PPJK)
     * Standard:
     * DR: 1-1200 Piutang Usaha Klien (AR)
     * CR: 4-1100 Pendapatan Jasa Pengurusan Kepabeanan (PPJK Fee)
     * CR: 4-1200 Pendapatan Jasa Trucking & Angkutan
     * CR: 4-1300 Pendapatan Handling & Biaya Pelayaran
     * CR: 2-1600 Hutang PPN Keluaran (PPN 1.1% PMK 71/2022)
     * CR: 1-1300 Piutang Talangan Pabean (Kredit Reimbursable Outlay)
     */
    public function recordClientInvoiceIssued(ClientInvoice $invoice, ?string $userId = null): ?JournalEntry
    {
        if (
            in_array(strtoupper((string) $invoice->status), ['DRAFT', 'VOID', 'CANCELLED'], true)
            || strtoupper((string) ($invoice->note_type ?? 'INVOICE')) === 'CREDIT_NOTE'
        ) {
            return null;
        }

        $totalTagihan = (float) $invoice->total_tagihan_idr;
        if ($totalTagihan <= 0) {
            return null;
        }

        $jasaPpjk = (float) $invoice->jasa_ppjk_idr;
        $trucking = (float) $invoice->biaya_trucking_idr;
        $pelayaran = (float) $invoice->biaya_pelayaran_idr;
        $ppnJasa = (float) $invoice->ppn_jasa_idr;
        $talanganPabean = (float) $invoice->talangan_pabean_idr;

        $lines = [];

        // Debit: Piutang Usaha Klien
        $lines[] = [
            'account_id' => self::getCoaId('1-1200'),
            'debit' => $totalTagihan,
            'credit' => 0,
        ];

        // Kredit: Pendapatan Jasa PPJK
        if ($jasaPpjk > 0) {
            $lines[] = [
                'account_id' => self::getCoaId('4-1100'),
                'debit' => 0,
                'credit' => $jasaPpjk,
            ];
        }

        // Kredit: Pendapatan Trucking
        if ($trucking > 0) {
            $lines[] = [
                'account_id' => self::getCoaId('4-1200'),
                'debit' => 0,
                'credit' => $trucking,
            ];
        }

        // Kredit: Pendapatan Handling & Pelayaran
        if ($pelayaran > 0) {
            $lines[] = [
                'account_id' => self::getCoaId('4-1300'),
                'debit' => 0,
                'credit' => $pelayaran,
            ];
        }

        // Kredit: Hutang PPN Keluaran
        if ($ppnJasa > 0) {
            $lines[] = [
                'account_id' => self::getCoaId('2-1600'),
                'debit' => 0,
                'credit' => $ppnJasa,
            ];
        }

        // Kredit: Penggantian Talangan Pabean Reimbursable (Pass-Through)
        if ($talanganPabean > 0) {
            $lines[] = [
                'account_id' => self::getCoaId('1-1300'),
                'debit' => 0,
                'credit' => $talanganPabean,
            ];
        }

        $memo = "Penerbitan Invoice {$invoice->invoice_no} a/n " . ($invoice->client?->name ?? 'Klien');
        $date = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();

        return self::createBalancedEntry('INVOICE', $invoice->id, $date, $memo, $lines, $userId);
    }

    /**
     * 2. AUTO-JOURNAL: Pelunasan Invoice Klien
     * Standard:
     * DR: Kas & Bank (BCA 1-1130)
     * CR: 1-1200 Piutang Usaha Klien (AR)
     */
    public function recordClientInvoicePayment(
        ClientInvoice $invoice,
        float $amount,
        ?CashBankAccount $account = null,
        ?string $paidDate = null,
        ?string $userId = null,
        ?string $paymentRefId = null
    ): ?JournalEntry {
        if ($amount <= 0) {
            return null;
        }

        $bankCoaId = self::getCoaForCashBank($account);
        $arCoaId = self::getCoaId('1-1200');
        if (!$bankCoaId || !$arCoaId) {
            return null;
        }

        $lines = [
            [
                'account_id' => $bankCoaId,
                'debit' => $amount,
                'credit' => 0,
            ],
            [
                'account_id' => $arCoaId,
                'debit' => 0,
                'credit' => $amount,
            ],
        ];

        $memo = "Pelunasan Invoice {$invoice->invoice_no} via " . ($account?->name ?? 'Rekening Bank');
        $date = $paidDate ?? now()->toDateString();

        return self::createBalancedEntry('INVOICE_PAYMENT', $paymentRefId ?: $invoice->id, $date, $memo, $lines, $userId);
    }

    /**
     * 2B. AUTO-JOURNAL: Pembayaran Gabungan Multi-Invoice + Kelebihan Bayar Otomatis Jadi Deposit Klien
     * Standard:
     * DR: Kas & Bank (1-1130 / 1-1120 / 1-1110) = Total Dana Diterima
     * CR: 1-1200 Piutang Usaha Klien (AR)       = Total Alokasi ke Invoice
     * CR: 2-1200 Titipan Uang Muka Pabean Klien = Kelebihan Bayar -> Deposit (jika > 0)
     *
     * @param  array<int, array{invoice: ClientInvoice, amount: float}>  $allocations
     */
    public function recordBatchClientPayment(
        array $allocations,
        ?ClientDeposit $overpayDeposit,
        float $totalReceived,
        ?CashBankAccount $account = null,
        ?string $paidDate = null,
        ?string $paymentRefId = null,
        ?string $userId = null
    ): ?JournalEntry {
        $totalReceived = round($totalReceived, 2);
        if ($totalReceived <= 0) {
            return null;
        }

        $totalAllocated = 0.0;
        $invNumbers = [];
        foreach ($allocations as $row) {
            $amt = round((float) ($row['amount'] ?? 0), 2);
            if ($amt > 0 && isset($row['invoice']) && $row['invoice'] instanceof ClientInvoice) {
                $totalAllocated += $amt;
                $invNumbers[] = $row['invoice']->invoice_no;
            }
        }
        $totalAllocated = round($totalAllocated, 2);
        $overpayAmount = $overpayDeposit ? round((float) $overpayDeposit->nominal, 2) : 0.0;

        $bankCoaId = self::getCoaForCashBank($account);
        $arCoaId = self::getCoaId('1-1200');
        $depositLiabilityCoaId = self::getCoaId('2-1200');

        if (!$bankCoaId) {
            return null;
        }
        if ($totalAllocated > 0 && !$arCoaId) {
            return null;
        }
        if ($overpayAmount > 0 && !$depositLiabilityCoaId) {
            return null;
        }

        $lines = [
            [
                'account_id' => $bankCoaId,
                'debit' => $totalReceived,
                'credit' => 0,
            ],
        ];

        if ($totalAllocated > 0) {
            $lines[] = [
                'account_id' => $arCoaId,
                'debit' => 0,
                'credit' => $totalAllocated,
            ];
        }

        if ($overpayAmount > 0) {
            $lines[] = [
                'account_id' => $depositLiabilityCoaId,
                'debit' => 0,
                'credit' => $overpayAmount,
            ];
        }

        $invLabel = empty($invNumbers)
            ? 'Invoice'
            : (count($invNumbers) > 3
                ? implode(', ', array_slice($invNumbers, 0, 3)) . ' (+' . (count($invNumbers) - 3) . ' lainnya)'
                : implode(', ', $invNumbers));

        $memo = 'Pelunasan ' . $invLabel
            . ($overpayDeposit ? " + Deposit Kelebihan Bayar {$overpayDeposit->deposit_no}" : '')
            . ' via ' . ($account?->name ?? 'Rekening Bank');
        $date = $paidDate ?? now()->toDateString();
        $refId = $paymentRefId ?: ('BATCH_PAY_' . ($overpayDeposit?->id ?? uniqid()));

        return self::createBalancedEntry('INVOICE_PAYMENT', $refId, $date, $memo, $lines, $userId);
    }

    /**
     * 3. AUTO-JOURNAL: Pengakuan Tagihan Vendor (Accounts Payable)
     * Standard:
     * DR: 5-1100 / 5-1200 / 5-1300 Beban Pokok Forwarding (HPP)
     * CR: 2-1100 / 2-1110 / 2-1120 Hutang Usaha Vendor (AP)
     */
    public function recordVendorBillApproved(VendorBill $bill, ?string $userId = null): ?JournalEntry
    {
        $amount = (float) $bill->amount;

        $expenseCoaId = match ($bill->vendor_type) {
            'TRUCKING' => self::getCoaId('5-1200'),
            'SHIPPING_LINE' => self::getCoaId('5-1100'),
            'TPS' => self::getCoaId('5-1300'),
            default => self::getCoaId('5-1400'),
        };

        $payableCoaId = match ($bill->vendor_type) {
            'TRUCKING' => self::getCoaId('2-1110'),
            'SHIPPING_LINE' => self::getCoaId('2-1100'),
            'TPS' => self::getCoaId('2-1120'),
            default => self::getCoaId('2-1100'),
        };

        if (!$expenseCoaId || !$payableCoaId) {
            return null;
        }

        $lines = [
            [
                'account_id' => $expenseCoaId,
                'debit' => $amount,
                'credit' => 0,
            ],
            [
                'account_id' => $payableCoaId,
                'debit' => 0,
                'credit' => $amount,
            ],
        ];

        $memo = "Pencatatan Tagihan Vendor [{$bill->vendor_type}] Ref: {$bill->ref_no}";
        $date = $bill->created_at ? $bill->created_at->format('Y-m-d') : now()->toDateString();

        return self::createBalancedEntry('VENDOR_BILL', $bill->id, $date, $memo, $lines, $userId);
    }

    /**
     * 4. AUTO-JOURNAL: Pembayaran Tagihan Vendor (AP Settlement)
     * Standard:
     * DR: 2-1100 / 2-1110 / 2-1120 Hutang Usaha Vendor (AP)
     * CR: Kas & Bank (BCA 1-1130 / Mandiri 1-1120 / Kas Kecil 1-1110)
     */
    public function recordVendorBillPayment(
        VendorBill $bill,
        float $amount,
        CashBankAccount $account,
        ?string $paidDate = null,
        ?string $userId = null,
        ?string $paymentRefId = null
    ): ?JournalEntry {
        $payableCoaId = match ($bill->vendor_type) {
            'TRUCKING' => self::getCoaId('2-1110'),
            'SHIPPING_LINE' => self::getCoaId('2-1100'),
            'TPS' => self::getCoaId('2-1120'),
            default => self::getCoaId('2-1100'),
        };

        $bankCoaId = self::getCoaForCashBank($account);
        if (!$payableCoaId || !$bankCoaId) {
            return null;
        }

        $lines = [
            [
                'account_id' => $payableCoaId,
                'debit' => $amount,
                'credit' => 0,
            ],
            [
                'account_id' => $bankCoaId,
                'debit' => 0,
                'credit' => $amount,
            ],
        ];

        $memo = "Pelunasan Tagihan Vendor {$bill->ref_no} via {$account->name}";
        $date = $paidDate ?? now()->toDateString();

        return self::createBalancedEntry('BILL_PAYMENT', $paymentRefId ?: $bill->id, $date, $memo, $lines, $userId);
    }

    /**
     * 5. AUTO-JOURNAL: Talangan Billing Bea Cukai (MPN G3)
     * Standard:
     * DR: 1-1300 Piutang Talangan Pabean (Reimbursable Outlay)
     * CR: 1-1120 Bank Mandiri (Billing Pabean MPN G3)
     */
    public function recordCustomsBillingPayment(
        Shipment $shipment,
        float $amount,
        ?CashBankAccount $account = null,
        ?string $paidDate = null,
        ?string $userId = null,
        bool $bypassEscrowCheck = false,
        ?string $bypassReason = null
    ): ?JournalEntry {
        $existing = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
            ->where('source_id', $shipment->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $requiredBilling = (float) ($shipment->ceisaDocument?->total_billing ?? 0);
        if ($shipment->ceisaDocument && $requiredBilling > 0 && ($amount + 0.01) < $requiredBilling) {
            throw new \DomainException(
                'Pembayaran Billing MPN G3 Ditolak: Nominal pembayaran kurang dari total billing bea cukai.'
            );
        }

        $actor = $userId ? User::with('roles')->find($userId) : auth()->user();

        // Gerbang Verifikasi Dana Talangan Masuk (Pre-Funding Escrow Gate - BR-05)
        if (!$bypassEscrowCheck) {
            $threshold = 5000000.0;
            if (Schema::hasTable('system_settings')) {
                $tariffSettings = SystemSetting::get('shipment_tariff_estimates', []);
                if (is_array($tariffSettings) && isset($tariffSettings['minimum_escrow_buffer'])) {
                    $threshold = (float) $tariffSettings['minimum_escrow_buffer'];
                }
            }

            $isEscrowCleared = false;

            // 1. Nominal <= batas minimum escrow buffer
            if ($amount <= $threshold) {
                $isEscrowCleared = true;
            }

            // 2. Cek apakah ada invoice talangan untuk shipment ini yang sudah berstatus PAID
            if (!$isEscrowCleared) {
                $isEscrowCleared = $shipment->invoices()
                    ->where('status', 'PAID')
                    ->where('talangan_pabean_idr', '>=', $amount)
                    ->exists();
            }

            // 3. Cek saldo deposit klien berstatus FUNDS_CLEARED / CONFIRMED dengan row lock & kurangi eksposur talangan aktif
            if (!$isEscrowCleared && $shipment->client_id) {
                $availableDeposit = (float) ClientDeposit::where('client_id', $shipment->client_id)
                    ->whereIn('status', ['FUNDS_CLEARED', 'CONFIRMED'])
                    ->where('saldo_sisa', '>', 0)
                    ->lockForUpdate()
                    ->sum('saldo_sisa');

                // Hitung eksposur talangan MPN G3 klien pada shipment lain yang belum tertagih/lunas
                $otherClientShipmentIds = Shipment::where('client_id', $shipment->client_id)
                    ->where('id', '!=', $shipment->id)
                    ->pluck('id');

                $activeExposure = 0.0;
                if ($otherClientShipmentIds->isNotEmpty()) {
                    $paidCustomsShipments = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
                        ->whereIn('source_id', $otherClientShipmentIds)
                        ->pluck('source_id');

                    if ($paidCustomsShipments->isNotEmpty()) {
                        $unsettledShipmentIds = $paidCustomsShipments->filter(function ($sid) {
                            return !\App\Models\ClientInvoice::where('shipment_id', $sid)
                                ->where('status', 'PAID')
                                ->where('talangan_pabean_idr', '>', 0)
                                ->exists();
                        });
                        if ($unsettledShipmentIds->isNotEmpty()) {
                            $activeExposure = (float) \App\Models\CeisaDocument::whereIn(
                                'id',
                                Shipment::whereIn('id', $unsettledShipmentIds)->pluck('ceisa_document_id')->filter()
                            )->sum('total_billing');
                        }
                    }
                }

                $netAvailableDeposit = max(0.0, $availableDeposit - $activeExposure);
                if ($netAvailableDeposit >= $amount) {
                    $isEscrowCleared = true;
                }
            }

            // 4. Otorisasi Direksi (R-OWN / R-ADM) dengan alasan bypass eksplisit (atau panggilan internal terotorisasi)
            $hasExecutiveApproval = $actor && (
                $actor->hasRole(['R-OWN', 'R-ADM']) ||
                $actor->hasPermission('setting.manage')
            ) && ($bypassReason !== null && trim($bypassReason) !== '');

            if (!$isEscrowCleared && !$hasExecutiveApproval) {
                throw new \DomainException(
                    'Pembayaran Billing MPN G3 Ditolak [Escrow Gate]: Saldo deposit klien FUNDS_CLEARED (setelah eksposur aktif) tidak mencukupi dan belum ada pelunasan talangan atau Bypass Direksi dengan alasan resmi (BR-05).'
                );
            }

            if (!$isEscrowCleared && $hasExecutiveApproval) {
                AuditLog::record(
                    'BYPASS_ESCROW_CUSTOMS_BILLING',
                    Shipment::class,
                    $shipment->id,
                    null,
                    ['amount' => $amount, 'reason' => $bypassReason],
                    $actor->id
                );
            }
        }

        $piutangTalanganCoaId = self::getCoaId('1-1300');
        $bankCoaId = $account ? self::getCoaForCashBank($account) : self::getCoaId('1-1120');

        $lines = [
            [
                'account_id' => $piutangTalanganCoaId,
                'debit' => $amount,
                'credit' => 0,
            ],
            [
                'account_id' => $bankCoaId,
                'debit' => 0,
                'credit' => $amount,
            ],
        ];

        $nomorAju = $shipment->ceisaDocument?->nomor_aju ?? $shipment->shipment_number;
        $memo = "Pembayaran Talangan Billing Bea Cukai (MPN G3) Aju: {$nomorAju}";
        $date = $paidDate ?? now()->toDateString();

        return self::createBalancedEntry('CUSTOMS_BILLING', $shipment->id, $date, $memo, $lines, $actor?->id ?? $userId);
    }

    /**
     * 5B. AUTO-JOURNAL: Penerimaan Setoran Deposit Klien (Escrow Liability)
     * DR: Kas & Bank (1-1130 / 1-1120 / 1-1110)
     * CR: 2-1200 Titipan Uang Muka Pabean Klien (Deposit)
     */
    public function recordClientDepositReceived(
        ClientDeposit $deposit,
        ?CashBankAccount $account = null,
        ?string $userId = null
    ): ?JournalEntry {
        $amount = (float) $deposit->nominal;
        if ($amount <= 0) {
            return null;
        }

        $bankCoaId = self::getCoaForCashBank($account);
        $depositLiabilityCoaId = self::getCoaId('2-1200');
        if (!$bankCoaId || !$depositLiabilityCoaId) {
            return null;
        }

        $lines = [
            ['account_id' => $bankCoaId, 'debit' => $amount, 'credit' => 0],
            ['account_id' => $depositLiabilityCoaId, 'debit' => 0, 'credit' => $amount],
        ];

        $memo = "Penerimaan Deposit Klien {$deposit->deposit_no} a/n " . ($deposit->client?->name ?? 'Klien');
        $date = $deposit->tanggal ? $deposit->tanggal->format('Y-m-d') : now()->toDateString();

        return self::createBalancedEntry('CLIENT_DEPOSIT', $deposit->id, $date, $memo, $lines, $userId);
    }

    /**
     * 5C. AUTO-JOURNAL: Penggunaan / Pemotongan Deposit Klien untuk Invoice atau Talangan
     * DR: 2-1200 Titipan Uang Muka Pabean Klien
     * CR: 1-1200 Piutang Usaha Klien (AR) [jika invoice] atau 1-1300 Piutang Talangan Pabean
     */
    public function recordClientDepositDeducted(
        ClientDeposit $deposit,
        ClientDepositUsage $usage,
        ?ClientInvoice $invoice = null,
        ?string $userId = null
    ): ?JournalEntry {
        $amount = (float) $usage->nominal_terpakai;
        if ($amount <= 0) {
            return null;
        }

        $depositLiabilityCoaId = self::getCoaId('2-1200');
        $creditCoaId = $invoice ? self::getCoaId('1-1200') : self::getCoaId('1-1300');
        if (!$depositLiabilityCoaId || !$creditCoaId) {
            return null;
        }

        $lines = [
            ['account_id' => $depositLiabilityCoaId, 'debit' => $amount, 'credit' => 0],
            ['account_id' => $creditCoaId, 'debit' => 0, 'credit' => $amount],
        ];

        $memo = $invoice
            ? "Pemotongan Deposit {$deposit->deposit_no} untuk Invoice {$invoice->invoice_no}"
            : "Pemotongan Deposit {$deposit->deposit_no}: {$usage->keterangan}";
        $date = $usage->tanggal ? $usage->tanggal->format('Y-m-d') : now()->toDateString();

        return self::createBalancedEntry('DEPOSIT_DEDUCTION', $usage->id, $date, $memo, $lines, $userId);
    }

    /**
     * 5E. AUTO-JOURNAL: Pencairan Expense Request Operasional
     */
    public function recordExpensePaid(
        \App\Models\ExpenseRequest $expense,
        CashBankAccount $account,
        string $paidDate,
        ?string $userId = null
    ): ?JournalEntry {
        $amount = (float) $expense->amount_idr;
        if ($amount <= 0) {
            return null;
        }

        $expenseCoaId = $expense->shipment_id
            ? (self::getCoaId('5-1400') ?? self::getCoaId('5-2100'))
            : (self::getCoaId('5-2400') ?? self::getCoaId('5-2300') ?? self::getCoaId('5-1400') ?? self::getCoaId('5-2100'));
        $bankCoaId = self::getCoaForCashBank($account);
        if (!$expenseCoaId || !$bankCoaId) {
            return null;
        }

        return self::createBalancedEntry(
            'EXPENSE_PAYMENT',
            $expense->id,
            $paidDate,
            "Pencairan Expense {$expense->request_no} ({$expense->category}): {$expense->description}",
            [
                ['account_id' => $expenseCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $bankCoaId, 'debit' => 0, 'credit' => $amount],
            ],
            $userId
        );
    }

    /**
     * 5F. AUTO-JOURNAL: Pembayaran Penebusan DO Pelayaran
     */
    public function recordDoPayment(
        \App\Models\DoPaymentRequest $doPayment,
        CashBankAccount $account,
        string $paidDate,
        ?string $userId = null
    ): ?JournalEntry {
        $amount = (float) $doPayment->amount_idr;
        if ($amount <= 0) {
            return null;
        }

        $expenseCoaId = self::getCoaId('5-1100') ?? self::getCoaId('5-1400');
        $bankCoaId = self::getCoaForCashBank($account);
        if (!$expenseCoaId || !$bankCoaId) {
            return null;
        }

        return self::createBalancedEntry(
            'DO_PAYMENT',
            $doPayment->id,
            $paidDate,
            "Pembayaran DO Pelayaran {$doPayment->request_no} ({$doPayment->vendor_name})",
            [
                ['account_id' => $expenseCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $bankCoaId, 'debit' => 0, 'credit' => $amount],
            ],
            $userId
        );
    }

    /**
     * 5G. AUTO-JOURNAL: Penyusutan Aset Tetap Berkala
     */
    public function recordAssetDepreciation(
        \App\Models\AssetDepreciationLog $log,
        \App\Models\Asset $asset,
        string $entryDate,
        ?string $userId = null
    ): ?JournalEntry {
        $amount = (float) $log->depreciation_amount_idr;
        if ($amount <= 0) {
            return null;
        }

        $depExpCoaId = self::getCoaId('5-4100') ?? self::getCoaId('5-3100') ?? self::getCoaId('5-2100');
        $accumDepCoaId = self::getCoaId('1-2200') ?? self::getCoaId('1-2100');
        if (!$depExpCoaId || !$accumDepCoaId) {
            return null;
        }

        return self::createBalancedEntry(
            'ASSET_DEPRECIATION',
            $log->id,
            $entryDate,
            "Penyusutan Aset {$asset->code} ({$asset->name}) Periode {$log->period_ym}",
            [
                ['account_id' => $depExpCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $accumDepCoaId, 'debit' => 0, 'credit' => $amount],
            ],
            $userId
        );
    }

    /**
     * 5G-2. AUTO-JOURNAL: Revaluasi / Penyesuaian Nilai Aset Tetap (Naik / Turun)
     */
    public function recordAssetValuationAdjustment(
        \App\Models\AssetValuationLog $log,
        \App\Models\Asset $asset,
        ?string $userId = null
    ): ?JournalEntry {
        $amount = abs((float) $log->adjustment_amount_idr);
        if ($amount <= 0) {
            return null;
        }

        $assetCoaId = match (strtoupper((string) $asset->category)) {
            'LAND', 'BUILDING' => self::getCoaId('1-2120') ?? self::getCoaId('1-2100'),
            'VEHICLE' => self::getCoaId('1-2110') ?? self::getCoaId('1-2100'),
            default => self::getCoaId('1-2100') ?? self::getCoaId('1-2110'),
        };
        if (!$assetCoaId) {
            return null;
        }

        $explicitCounterId = ($log->counter_coa_id && ChartOfAccount::where('id', $log->counter_coa_id)->where('is_active', true)->exists())
            ? $log->counter_coa_id
            : null;

        if (strtoupper((string) $log->direction) === 'UP') {
            $counterCoaId = $explicitCounterId
                ?? self::getCoaId('3-2200')
                ?? self::getCoaId('4-2100')
                ?? self::getCoaId('3-1100');
            if (!$counterCoaId) {
                return null;
            }
            $lines = [
                ['account_id' => $assetCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $counterCoaId, 'debit' => 0, 'credit' => $amount],
            ];
            $dirLabel = 'Revaluasi Naik';
        } else {
            $counterCoaId = $explicitCounterId
                ?? self::getCoaId('5-4200')
                ?? self::getCoaId('5-4100')
                ?? self::getCoaId('5-2400');
            $creditAssetCoaId = $asset->category === 'LAND'
                ? $assetCoaId
                : (self::getCoaId('1-2200') ?? $assetCoaId);
            if (!$counterCoaId || !$creditAssetCoaId) {
                return null;
            }
            $lines = [
                ['account_id' => $counterCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $creditAssetCoaId, 'debit' => 0, 'credit' => $amount],
            ];
            $dirLabel = 'Penurunan Nilai';
        }

        $entryDate = $log->valuation_date
            ? \Carbon\Carbon::parse($log->valuation_date)->toDateString()
            : now()->toDateString();

        return self::createBalancedEntry(
            'ASSET_VALUATION',
            $log->id,
            $entryDate,
            "{$dirLabel} Aset {$asset->code} ({$asset->name}): {$log->reason}",
            $lines,
            $userId
        );
    }

    /**
     * 5H. AUTO-JOURNAL: Mutasi Kas/Bank Manual atau Saldo Awal Pembukaan Rekening
     */
    public function recordCashBankManualMutation(
        CashBankAccount $account,
        CashBankTransaction $trx,
        string $trxType,
        ?string $userId = null,
        ?string $counterCoaId = null
    ): ?JournalEntry {
        $amount = abs((float) $trx->amount);
        if ($amount <= 0) {
            return null;
        }

        $bankCoaId = self::getCoaForCashBank($account);
        if (!$bankCoaId) {
            return null;
        }

        $explicitCounterId = ($counterCoaId && ChartOfAccount::where('id', $counterCoaId)->where('is_active', true)->exists())
            ? $counterCoaId
            : null;

        if ($trxType === 'OPENING_BALANCE') {
            $counterCoaId = $explicitCounterId ?? self::getCoaId('3-1100');
            if (!$counterCoaId) {
                return null;
            }
            $lines = [
                ['account_id' => $bankCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $counterCoaId, 'debit' => 0, 'credit' => $amount],
            ];
        } elseif ((float) $trx->amount >= 0) {
            $counterCoaId = $explicitCounterId
                ?? self::getCoaId('4-2100')
                ?? self::getCoaId('4-1300')
                ?? self::getCoaId('4-1100');
            if (!$counterCoaId) {
                return null;
            }
            $lines = [
                ['account_id' => $bankCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $counterCoaId, 'debit' => 0, 'credit' => $amount],
            ];
        } else {
            $counterCoaId = $explicitCounterId
                ?? self::getCoaId('5-2400')
                ?? self::getCoaId('5-2300')
                ?? self::getCoaId('5-1400')
                ?? self::getCoaId('5-2100');
            if (!$counterCoaId) {
                return null;
            }
            $lines = [
                ['account_id' => $counterCoaId, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $bankCoaId, 'debit' => 0, 'credit' => $amount],
            ];
        }

        $date = $trx->trx_date ? \Carbon\Carbon::parse($trx->trx_date)->toDateString() : now()->toDateString();

        return self::createBalancedEntry(
            $trxType === 'OPENING_BALANCE' ? 'CASH_OPENING' : 'MANUAL_CASH',
            $trx->id,
            $date,
            (string) $trx->description,
            $lines,
            $userId
        );
    }

    /**
     * 5D. AUTO-JOURNAL: Transfer / Pindah Buku Antar-Rekening Kas & Bank
     * DR: COA Rekening Tujuan
     * CR: COA Rekening Asal
     */
    public function recordCashBankTransfer(
        CashBankAccount $from,
        CashBankAccount $to,
        float $amount,
        string $date,
        string $refId,
        ?string $notes = null,
        ?string $userId = null
    ): ?JournalEntry {
        if ($amount <= 0) {
            return null;
        }

        $toCoaId = self::getCoaForCashBank($to);
        $fromCoaId = self::getCoaForCashBank($from);
        if (!$toCoaId || !$fromCoaId) {
            return null;
        }

        $lines = [
            ['account_id' => $toCoaId, 'debit' => $amount, 'credit' => 0],
            ['account_id' => $fromCoaId, 'debit' => 0, 'credit' => $amount],
        ];

        $memo = "Pindah buku kas/bank dari {$from->name} ke {$to->name}" . ($notes ? " ({$notes})" : '');

        return self::createBalancedEntry('CASH_TRANSFER', $refId, $date, $memo, $lines, $userId);
    }

    /**
     * 6. AUTO-JOURNAL: Saldo Awal Modal Disetor & Rekening Kas/Bank
     * DR: Kas Kecil (1-1110)
     * DR: Bank Mandiri MPN G3 (1-1120)
     * DR: Bank BCA (1-1130)
     * CR: Modal Disetor Saham (3-1100)
     */
    public function recordOpeningBalance(): ?JournalEntry
    {
        $existing = JournalEntry::where('source_type', 'OPENING_BALANCE')->first();
        if ($existing) {
            return $existing;
        }

        $entryDate = '2026-01-01';

        // Cek apakah tanggal transaksi berada di periode akuntansi yang telah dikunci
        if (\App\Models\AccountingPeriod::isDateLocked($entryDate)) {
            return null;
        }

        $kasCoaId = self::getCoaId('1-1110');
        $mandiriCoaId = self::getCoaId('1-1120');
        $bcaCoaId = self::getCoaId('1-1130');
        $equityCoaId = self::getCoaId('3-1100');

        if (!$kasCoaId || !$mandiriCoaId || !$bcaCoaId || !$equityCoaId) {
            return null;
        }

        $config = \App\Models\SystemSetting::get('accounting_initial_balance_config', [
            'bca_balance' => 450000000.00,
            'mandiri_balance' => 380000000.00,
            'kas_kecil_balance' => 20000000.00,
            'description' => 'Saldo Awal Modal Disetor Pemilik & Likuiditas Rekening Kas/Bank',
        ]);

        $bcaInit = (float) ($config['bca_balance'] ?? 450000000.00);
        $mandiriInit = (float) ($config['mandiri_balance'] ?? 380000000.00);
        $kasInit = (float) ($config['kas_kecil_balance'] ?? 20000000.00);
        $totalCapital = $bcaInit + $mandiriInit + $kasInit;
        $memo = $config['description'] ?? 'Saldo Awal Modal Disetor Pemilik & Likuiditas Rekening Kas/Bank';

        $lines = [
            ['account_id' => $kasCoaId, 'debit' => $kasInit, 'credit' => 0],
            ['account_id' => $mandiriCoaId, 'debit' => $mandiriInit, 'credit' => 0],
            ['account_id' => $bcaCoaId, 'debit' => $bcaInit, 'credit' => 0],
            ['account_id' => $equityCoaId, 'debit' => 0, 'credit' => $totalCapital],
        ];

        return self::createBalancedEntry(
            'OPENING_BALANCE',
            'CAPITAL-INIT',
            $entryDate,
            $memo,
            $lines
        );
    }

    /**
     * AUTO-JOURNAL: Pencairan Penggajian (Payroll Disbursement)
     * DR: Beban Gaji & Upah Karyawan (5-2100)
     * DR: Beban BPJS Perusahaan (5-2110)
     * CR: Hutang PPh Pasal 21 Karyawan (2-1800)
     * CR: Hutang Biaya Akrual / BPJS (2-1300)
     * CR: Piutang Talangan / Kasbon Karyawan (1-1300)
     * CR: Bank BCA (1-1130)
     */
    public function recordPayrollDisbursement(\App\Models\PayrollRun $payrollRun): ?JournalEntry
    {
        $existing = JournalEntry::where('source_type', 'PAYROLL_RUN')
            ->where('source_id', $payrollRun->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $entryDate = now()->format('Y-m-d');

        // Cek apakah tanggal transaksi berada di periode akuntansi yang telah dikunci
        if (\App\Models\AccountingPeriod::isDateLocked($entryDate)) {
            throw new \DomainException(
                "Posting Jurnal ditolak: Tanggal transaksi [{$entryDate}] berada pada periode buku akuntansi yang telah DIKUNCI / DITUTUP."
            );
        }

        $payrollRun->load('payslips.lines');

        $totalGross = (float) $payrollRun->payslips->sum('gross');
        $totalNet = (float) $payrollRun->payslips->sum('net');

        $totalPph21 = 0.0;
        $totalBpjsKaryawan = 0.0;
        $totalBpjsPerusahaan = 0.0;
        $totalKasbon = 0.0;
        $totalLateFine = 0.0;

        foreach ($payrollRun->payslips as $slip) {
            foreach ($slip->lines as $line) {
                $labelLower = strtolower($line->label);
                $amount = (float) $line->amount;

                if (str_contains($labelLower, 'pph 21') || str_contains($labelLower, 'pajak penghasilan')) {
                    $totalPph21 += $amount;
                } elseif (str_contains($labelLower, 'kasbon')) {
                    $totalKasbon += $amount;
                } elseif ($line->kind === 'DEDUCTION' && (str_contains($labelLower, 'denda') || str_contains($labelLower, 'keterlambatan'))) {
                    $totalLateFine += $amount;
                } elseif ($line->kind === 'DEDUCTION' && (str_contains($labelLower, 'bpjs') || str_contains($labelLower, 'jht') || str_contains($labelLower, 'jp'))) {
                    $totalBpjsKaryawan += $amount;
                } elseif ($line->kind === 'COMPANY_BPJS') {
                    $totalBpjsPerusahaan += $amount;
                }
            }
        }

        $totalBpjsCombined = $totalBpjsKaryawan + $totalBpjsPerusahaan;
        $pph21Debit = $totalPph21 < 0 ? abs($totalPph21) : 0.0;
        $pph21Credit = $totalPph21 > 0 ? $totalPph21 : 0.0;
        $payrollSalaryExpenseDebit = max(0.0, round($totalGross - $totalLateFine, 2));

        $lines = [
            // DEBIT
            ['account_id' => self::getCoaId('5-2100'), 'debit' => $payrollSalaryExpenseDebit, 'credit' => 0],
            ['account_id' => self::getCoaId('5-2110'), 'debit' => $totalBpjsPerusahaan, 'credit' => 0],
            ['account_id' => self::getCoaId('2-1800'), 'debit' => $pph21Debit, 'credit' => $pph21Credit],
            // KREDIT
            ['account_id' => self::getCoaId('2-1300'), 'debit' => 0, 'credit' => $totalBpjsCombined],
            ['account_id' => self::getCoaId('1-1300'), 'debit' => 0, 'credit' => $totalKasbon],
            ['account_id' => self::getCoaId('1-1130'), 'debit' => 0, 'credit' => $totalNet],
        ];

        $entryDate = now()->format('Y-m-d');

        return self::createBalancedEntry(
            'PAYROLL_RUN',
            $payrollRun->id,
            $entryDate,
            "Pencairan Gaji Pegawai & Iuran BPJS Periode {$payrollRun->period}",
            $lines
        );
    }

    /**
     * Sinkronisasi Seluruh Transaksi Lampau yang Belum Terjurnal (Idempotent Backfill)
     */
    public function syncHistoricalTransactions(): array
    {
        // 1. Pastikan saldo awal modal disetor tercatat
        $this->recordOpeningBalance();

        $invoicesJournaled = 0;
        $billsJournaled = 0;

        $defaultBca = CashBankAccount::where('bank', 'like', '%BCA%')->first();
        $defaultAccount = $defaultBca ?? CashBankAccount::first();

        ClientInvoice::whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
            ->orderBy('id')
            ->chunk(200, function ($invoices) use (&$invoicesJournaled, $defaultAccount) {
                foreach ($invoices as $inv) {
                    $entry = $this->recordClientInvoiceIssued($inv);
                    if ($entry && $entry->wasRecentlyCreated) {
                        $invoicesJournaled++;
                    }

                    if ($inv->status === 'PAID') {
                        $cashSettled = max(0.0, (float) $inv->total_tagihan_idr - (float) ($inv->deposit_deducted_idr ?? 0));
                        if ($cashSettled > 0) {
                            $payEntry = $this->recordClientInvoicePayment(
                                $inv,
                                $cashSettled,
                                $defaultAccount,
                                $inv->paid_at ? $inv->paid_at->format('Y-m-d') : null
                            );
                            if ($payEntry && $payEntry->wasRecentlyCreated) {
                                $invoicesJournaled++;
                            }
                        }
                    }
                }
            });

        VendorBill::whereIn('status', ['APPROVED', 'PAID'])
            ->orderBy('id')
            ->chunk(200, function ($bills) use (&$billsJournaled, $defaultAccount) {
                foreach ($bills as $bill) {
                    $entry = $this->recordVendorBillApproved($bill);
                    if ($entry && $entry->wasRecentlyCreated) {
                        $billsJournaled++;
                    }

                    if ($bill->status === 'PAID') {
                        $payEntry = $this->recordVendorBillPayment(
                            $bill,
                            (float) $bill->amount,
                            $defaultAccount,
                            $bill->updated_at ? $bill->updated_at->format('Y-m-d') : null
                        );
                        if ($payEntry && $payEntry->wasRecentlyCreated) {
                            $billsJournaled++;
                        }
                    }
                }
            });

        return [
            'invoices_journaled' => $invoicesJournaled,
            'bills_journaled' => $billsJournaled,
        ];
    }

    /**
     * Pembalikan Jurnal (Reversal Entry) dengan membalik posisi Debit & Kredit
     * dan menjaga idempotency agar satu jurnal tidak dibalik dua kali.
     */
    public function reverseEntry(
        JournalEntry $original,
        string $reason,
        ?string $reverseDate = null,
        ?string $userId = null
    ): ?JournalEntry {
        $original->loadMissing('lines');

        $alreadyReversed = JournalEntry::where('source_type', 'REVERSAL')
            ->where('source_id', $original->id)
            ->exists();
        if ($alreadyReversed) {
            return null;
        }

        $lines = [];
        foreach ($original->lines as $line) {
            $lines[] = [
                'account_id' => $line->account_id,
                'debit' => (float) $line->credit,
                'credit' => (float) $line->debit,
            ];
        }

        if (empty($lines)) {
            return null;
        }

        $date = $reverseDate ?? now()->toDateString();
        $memo = $reason !== '' ? $reason : "Pembalikan Jurnal #{$original->id}: {$original->memo}";

        return self::createBalancedEntry('REVERSAL', $original->id, $date, $memo, $lines, $userId);
    }
}
