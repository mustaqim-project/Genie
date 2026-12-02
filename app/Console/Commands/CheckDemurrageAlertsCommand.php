<?php

namespace App\Console\Commands;

use App\Mail\DemurrageAlertMail;
use App\Models\AuditLog;
use App\Models\CrmContact;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Models\Todo;
use App\Models\User;
use App\Services\Crm\MetaWabaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class CheckDemurrageAlertsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'shipment:check-demurrage {--dry-run : Simulasi tanpa membuat to-do/notifikasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pemeriksaan harian sisa Free Time kontainer & penerbitan alert mitigasi Demurrage (H-3, H-2, H-1)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $this->info('Menjalankan audit sisa Free Time kontainer pelabuhan...');

        // Ambil seluruh pengapalan aktif lintas tenant/PIC (baik yang menunggu rilis DO via free_time_expired_at maupun DO_RELEASED menunggu Gate Out via do_expired_at)
        $activeShipments = Shipment::withoutGlobalScopes()
            ->where(function ($q) {
                $q->whereNotNull('free_time_expired_at')
                    ->orWhereNotNull('do_expired_at');
            })
            ->whereNotIn('status_tahap', [
                'GATE_OUT',
                'TRAFFIC_GATE_OUT',
                'DELIVERED',
                'DELIVERED_POD',
                'INVOICED_P19',
                'COMPLETED',
            ])
            ->with(['client', 'vendor', 'pics.user'])
            ->get()
            ->filter(function ($s) {
                // Jika DO sudah rilis, hanya pantau jika ada do_expired_at
                if (($s->status_do === 'DO_RELEASED' || $s->status_tahap === 'DO_RELEASED') && !$s->do_expired_at) {
                    return false;
                }
                return true;
            });

        $warnCount = 0;
        $criticalCount = 0;

        $opsManager = User::whereHas('roles', function ($q) {
            $q->whereIn('code', ['R-MGR', 'R-DO', 'R-ADM']);
        })->first();

        $thresholdConfig = SystemSetting::get('demurrage_threshold_config', []);
        $alertDays = $thresholdConfig['alert_days'] ?? [3, 2, 1];
        $maxAlertDay = !empty($alertDays) ? max($alertDays) : 3;

        $todayStr = now()->toDateString();

        foreach ($activeShipments as $shipment) {
            $targetExpiry = ($shipment->status_do === 'DO_RELEASED' || $shipment->status_tahap === 'DO_RELEASED')
                ? ($shipment->do_expired_at ?? $shipment->free_time_expired_at)
                : ($shipment->free_time_expired_at ?? $shipment->do_expired_at);

            if (!$targetExpiry) {
                continue;
            }

            $daysLeft = (int) now()->diffInDays($targetExpiry, false);

            if ($daysLeft <= $maxAlertDay) {
                $urgency = $daysLeft <= 1 ? 'CRITICAL' : ($daysLeft <= 2 ? 'HIGH' : 'MEDIUM');
                $statusText = $daysLeft < 0
                    ? 'KEDALUWARSA (' . abs($daysLeft) . ' hari lalu)'
                    : "Sisa {$daysLeft} hari";

                $this->warn("Shipment [{$shipment->project_no}] BL: {$shipment->nomor_bl_awb} - {$statusText} (Batas: {$targetExpiry->format('d/m/Y')})");

                if ($isDryRun) {
                    if ($daysLeft <= 1) {
                        $criticalCount++;
                    } else {
                        $warnCount++;
                    }
                    continue;
                }

                // Deduplikasi per shipment per hari kalender (cegah To-Do, Email, dan WA duplikat di hari yang sama)
                $alreadyAlertedToday = AuditLog::where('action', 'DEMURRAGE_ALERT_TRIGGERED')
                    ->where('object_type', 'Shipment')
                    ->where('object_id', $shipment->id)
                    ->whereDate('created_at', $todayStr)
                    ->exists();

                if ($alreadyAlertedToday) {
                    $this->line(" -> Dilewati (alert hari ini sudah dikirim untuk {$shipment->project_no}).");
                    continue;
                }

                // 1. Buat To-Do eskalasi ke PIC DO shipment & Ops Manager (priority enum: LOW, MEDIUM, HIGH, URGENT)
                $doPicUser = $shipment->pics?->firstWhere('process_code', 'do')?->user;
                $assigneeUser = $doPicUser ?? $opsManager;
                if ($assigneeUser) {
                    Todo::firstOrCreate(
                        [
                            'shipment_id' => $shipment->id,
                            'assigned_to_user_id' => $assigneeUser->id,
                            'category' => 'DO_OPERATIONS',
                        ],
                        [
                            'title' => "ALERT DEMURRAGE: {$shipment->project_no} / {$shipment->nomor_kontainer} ({$statusText})",
                            'description' => "Kontainer {$shipment->nomor_kontainer} (BL: {$shipment->nomor_bl_awb}) mendekati batas Free Time / DO ({$targetExpiry->format('d/m/Y')}). Segera selesaikan penebusan DO dan penarikan armada trucking.",
                            'due_date' => $targetExpiry->toDateString(),
                            'priority' => $urgency === 'CRITICAL' ? 'URGENT' : 'HIGH',
                            'status' => 'TODO',
                            'created_by_user_id' => $assigneeUser->id,
                        ]
                    );
                }

                // 2. Kirim Email Eskalasi ke PIC DO, Manager/DO & Klien
                $emailRecipients = collect([
                    $doPicUser?->email,
                    $opsManager?->email,
                    $shipment->client?->email,
                ])->filter(fn ($e) => is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL))
                    ->unique()
                    ->values()
                    ->all();

                if (!empty($emailRecipients)) {
                    try {
                        Mail::to($emailRecipients)->send(new DemurrageAlertMail($shipment, $daysLeft, $urgency));
                    } catch (\Throwable $e) {
                        Log::warning("Gagal mengirim email demurrage untuk {$shipment->project_no}: " . $e->getMessage());
                    }
                }

                // 3. Kirim WhatsApp Alert via MetaWabaService & rekam CrmConversation / CrmMessage OUTBOUND
                $rawPhone = $shipment->client?->phone ?: ($doPicUser?->phone ?: $opsManager?->phone);
                if (is_string($rawPhone) && trim($rawPhone) !== '') {
                    $normalizedPhone = preg_replace('/[^0-9]/', '', $rawPhone);
                    if (str_starts_with($normalizedPhone, '08')) {
                        $normalizedPhone = '62' . substr($normalizedPhone, 1);
                    }

                    if ($normalizedPhone !== '') {
                        $waMessage = "[{$urgency} DEMURRAGE ALERT]\n"
                            . "Proyek: {$shipment->project_no}\n"
                            . "B/L: {$shipment->nomor_bl_awb}\n"
                            . "Kontainer: {$shipment->nomor_kontainer}\n"
                            . "Status Free Time: {$statusText} (Batas: {$targetExpiry->format('d/m/Y')})\n"
                            . "Mohon segera tindak lanjuti penebusan DO & Gate-Out TPS.";

                        $waResult = app(MetaWabaService::class)->sendTextMessage($normalizedPhone, $waMessage);

                        if ($waResult['success'] ?? false) {
                            $this->recordOutboundWhatsAppCrm($shipment, $normalizedPhone, $waMessage);
                        }
                    }
                }

                // 4. Catat jejak audit untuk deduplikasi harian
                AuditLog::record('DEMURRAGE_ALERT_TRIGGERED', 'Shipment', $shipment->id, null, [
                    'project_no' => $shipment->project_no,
                    'nomor_bl_awb' => $shipment->nomor_bl_awb,
                    'nomor_kontainer' => $shipment->nomor_kontainer,
                    'days_left' => $daysLeft,
                    'urgency' => $urgency,
                    'free_time_expired_at' => $shipment->free_time_expired_at->toDateTimeString(),
                ]);

                if ($daysLeft <= 1) {
                    $criticalCount++;
                } else {
                    $warnCount++;
                }
            }
        }

        $this->info("Pemeriksaan selesai. Terdeteksi {$criticalCount} kontainer kritis (<= H-1) dan {$warnCount} kontainer peringatan (H-2 s.d H-3).");

        return Command::SUCCESS;
    }

    protected function recordOutboundWhatsAppCrm(Shipment $shipment, string $normalizedPhone, string $messageBody): void
    {
        try {
            $channel = DB::table('crm_channels')->where('kind', 'WHATSAPP')->first();
            if ($channel) {
                $channelId = (string) $channel->id;
            } else {
                $channelId = (string) Str::uuid();
                DB::table('crm_channels')->insert([
                    'id' => $channelId,
                    'kind' => 'WHATSAPP',
                    'label' => 'WhatsApp Meta WABA Resmi',
                    'external_id' => config('services.meta.phone_number_id'),
                    'status' => 'ACTIVE',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $contact = CrmContact::firstOrCreate(
                ['phone' => '+' . $normalizedPhone],
                [
                    'client_id' => $shipment->client_id,
                    'name' => $shipment->client?->name ?? "Kontak +{$normalizedPhone}",
                ]
            );

            $conversation = CrmConversation::firstOrCreate(
                [
                    'contact_id' => $contact->id,
                    'channel_id' => $channelId,
                ],
                [
                    'status' => 'OPEN',
                    'last_message_at' => now(),
                ]
            );

            CrmMessage::create([
                'conversation_id' => $conversation->id,
                'direction' => 'OUTBOUND',
                'body' => $messageBody,
                'sent_by' => 'BOT',
                'ai_generated' => false,
                'created_at' => now(),
            ]);

            $conversation->update(['last_message_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat CrmMessage demurrage untuk {$shipment->project_no}: " . $e->getMessage());
        }
    }
}
