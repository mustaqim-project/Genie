<?php

use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OFFICIAL_NAME = 'PT Agung Trans Solusindo';

    private const OFFICIAL_NPWP = '0905566048034000';

    private const OFFICIAL_NITKU = '0905566048034000000000';

    private const OFFICIAL_ADDRESS = 'THE MANSION TOWER FONTANA LT.30 UNIT BF-30BI JL TREMBESI BANDAR BARU KOMPLEK KEMAYORAN D4 RT. 000 RW. 000, PADEMANGAN TIMUR, PADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA';

    public function up(): void
    {
        if (Schema::hasTable('system_settings')) {
            $this->syncSystemSettings();
        }

        if (Schema::hasTable('document_templates')) {
            $this->cleanDocumentTemplates();
        }

        if (Schema::hasTable('email_accounts')) {
            $this->cleanEmailAccounts();
        }

        if (Schema::hasTable('whatsapp_settings')) {
            DB::table('whatsapp_settings')
                ->whereIn('verified_name', ['PT AGUNG TRANS LOGISTICS', 'PT Agung Trans Logistics', 'PT GENIE Logistik Indonesia', 'PT GENIE LOGISTIK INDONESIA'])
                ->update(['verified_name' => self::OFFICIAL_NAME, 'updated_at' => now()]);
        }

        if (Schema::hasTable('crm_templates')) {
            foreach (DB::table('crm_templates')->get() as $row) {
                $updates = [];
                if (is_string($row->footer_text) && str_contains(strtolower($row->footer_text), 'logistics') || str_contains(strtolower((string) $row->footer_text), 'genie logistik')) {
                    $updates['footer_text'] = str_ireplace(
                        ['PT Agung Trans Logistics', 'PT GENIE Logistik Indonesia', 'PT GENIE LOGISTIK INDONESIA'],
                        self::OFFICIAL_NAME,
                        (string) $row->footer_text
                    );
                }
                if (is_string($row->buttons) && str_contains($row->buttons, 'genie.agungtrans.com')) {
                    $updates['buttons'] = str_replace('https://genie.agungtrans.com', 'https://bo.agungtranssolusindo.co.id', $row->buttons);
                }
                if (!empty($updates)) {
                    $updates['updated_at'] = now();
                    DB::table('crm_templates')->where('id', $row->id)->update($updates);
                }
            }
        }

        if (Schema::hasTable('social_media_accounts')) {
            DB::table('social_media_accounts')
                ->whereIn('account_name', ['PT Agung Trans Forwarding & Supply Chain', 'Agung Trans Logistics Indonesia', 'PT Agung Trans Forwarding Services', 'Agung Trans Logistics'])
                ->update(['account_name' => self::OFFICIAL_NAME, 'updated_at' => now()]);
        }

        if (Schema::hasTable('ceisa_documents')) {
            $this->cleanCeisaDocumentsPlaceholders();
        }

        SystemSetting::loadIntoConfig();
    }

    public function down(): void
    {
        // Data-sync migration is intentionally non-destructive on rollback.
    }

    protected function syncSystemSettings(): void
    {
        SystemSetting::set('company_name', self::OFFICIAL_NAME, 'company', 'Nama Resmi Perusahaan');
        SystemSetting::set('company_npwp', self::OFFICIAL_NPWP, 'company', 'NPWP 15/16 Digit');
        SystemSetting::set('company_address', self::OFFICIAL_ADDRESS, 'company', 'Alamat Resmi Sesuai NIB');

        $existingProfile = SystemSetting::get('company_profile', []);
        $profile = is_array($existingProfile) ? $existingProfile : [];
        $profile['name'] = self::OFFICIAL_NAME;
        $profile['npwp'] = self::OFFICIAL_NPWP;
        $profile['address'] = self::OFFICIAL_ADDRESS;
        if (empty($profile['email']) || str_contains(strtolower((string) $profile['email']), 'genie-logistics')) {
            $profile['email'] = 'admin@agungtranssolusindo.com';
        }
        if (empty($profile['phone']) || trim((string) $profile['phone']) === '+62 21 5299 8000') {
            $profile['phone'] = '02138882136';
        }
        SystemSetting::set(
            'company_profile',
            $profile,
            'company',
            'Identitas resmi perusahaan, legalitas PPJK, NPWP, dan kontak operasional'
        );

        $doTpl = SystemSetting::get('template_do_request', null);
        if (is_array($doTpl)) {
            $doTpl['company_name'] = self::OFFICIAL_NAME;
            $sub = (string) ($doTpl['company_subtitle'] ?? '');
            if ($sub === '' || str_contains($sub, 'Enggano') || str_contains($sub, '03.882.910') || str_contains($sub, 'Pelabuhan Nusantara') || str_contains($sub, 'GENIE')) {
                $doTpl['company_subtitle'] = "International Freight Forwarder & Customs Brokerage (PPJK)\n"
                    . self::OFFICIAL_ADDRESS . " | Telp: 02138882136\n"
                    . 'Email: do@agungtranssolusindo.com | NPWP: ' . self::OFFICIAL_NPWP;
            }
            $instr = (string) ($doTpl['instruksi_rilis'] ?? '');
            if (str_contains($instr, 'do-desk@agungtrans.co.id') || str_contains($instr, 'genie-logistics')) {
                $doTpl['instruksi_rilis'] = str_replace(['do-desk@agungtrans.co.id', 'do@genie-logistics.id'], 'do@agungtranssolusindo.com', $instr);
            }
            SystemSetting::set('template_do_request', $doTpl, 'template', 'Template surat permohonan rilis DO pelayaran');
        }

        // Scrub any placeholder brand strings across all system_settings entries
        foreach (DB::table('system_settings')->get() as $row) {
            if (in_array($row->key, ['company_name', 'company_npwp', 'company_address', 'company_profile', 'template_do_request'], true)) {
                continue;
            }
            if (SystemSetting::isSecretKey((string) $row->key)) {
                continue;
            }

            $raw = (string) ($row->value ?? '');
            $cleaned = $this->replacePlaceholders($raw);
            if ($cleaned !== $raw) {
                $decoded = json_decode($cleaned, true);
                SystemSetting::set(
                    (string) $row->key,
                    json_last_error() === JSON_ERROR_NONE ? $decoded : $cleaned,
                    (string) ($row->group ?? 'general'),
                    $row->description
                );
            }
        }
    }

    protected function cleanDocumentTemplates(): void
    {
        foreach (DB::table('document_templates')->get() as $row) {
            $updates = [];
            foreach (['subject', 'body', 'footer_notes', 'terms_and_conditions'] as $col) {
                $val = $row->{$col} ?? null;
                if (!is_string($val) || $val === '') {
                    continue;
                }
                $cleaned = $this->replacePlaceholders($val);
                if ($cleaned !== $val) {
                    $updates[$col] = $cleaned;
                }
            }
            if (!empty($updates)) {
                $updates['updated_at'] = now();
                DB::table('document_templates')->where('id', $row->id)->update($updates);
            }
        }
    }

    protected function cleanEmailAccounts(): void
    {
        foreach (DB::table('email_accounts')->get() as $row) {
            $updates = [];
            foreach (['email_address', 'display_name', 'reply_to', 'signature_html'] as $col) {
                $val = $row->{$col} ?? null;
                if (!is_string($val) || $val === '') {
                    continue;
                }
                $cleaned = $this->replacePlaceholders($val);
                $cleaned = preg_replace('/\bGENIE\s+(Finance|Customs|Traffic|Human Resources|Delivery Order)/i', 'PT Agung Trans Solusindo - $1', $cleaned) ?? $cleaned;
                if ($cleaned !== $val) {
                    $updates[$col] = $cleaned;
                }
            }
            if (!empty($updates)) {
                $updates['updated_at'] = now();
                DB::table('email_accounts')->where('id', $row->id)->update($updates);
            }
        }
    }

    protected function cleanCeisaDocumentsPlaceholders(): void
    {
        $placeholderAddresses = [
            'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara',
            'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok',
            'Jl. Enggano Raya No. 45, Tanjung Priok, Jakarta Utara 14310',
            'Jl. Trembesi No.Blok D, Pademangan Tim., Kec. Pademangan, Jakarta Utara, DKI Jakarta 14410, Indonesia',
        ];
        $placeholderNpwps = ['012345678012000', '012345678012000000000', '01.234.567.8-012.000', '03.882.910.4-041.000'];

        foreach (DB::table('ceisa_documents')->whereNull('deleted_at')->get() as $doc) {
            $updates = [];
            $dirtyName = is_string($doc->nama_perusahaan_lokal) && (
                stripos($doc->nama_perusahaan_lokal, 'GENIE LOGIST') !== false
                || strcasecmp(trim($doc->nama_perusahaan_lokal), 'PT Agung Trans Logistics') === 0
            );
            if ($dirtyName) {
                $updates['nama_perusahaan_lokal'] = self::OFFICIAL_NAME;
            }

            $cleanLocalNpwp = preg_replace('/\D/', '', (string) ($doc->npwp_perusahaan_lokal ?? ''));
            if (in_array((string) $doc->npwp_perusahaan_lokal, $placeholderNpwps, true) || $cleanLocalNpwp === '012345678012000') {
                $updates['npwp_perusahaan_lokal'] = self::OFFICIAL_NPWP;
            }

            $payload = is_string($doc->raw_payload) ? json_decode($doc->raw_payload, true) : null;
            if (is_array($payload) && !empty($payload['entitas']) && is_array($payload['entitas'])) {
                $changedPayload = false;
                foreach ($payload['entitas'] as &$ent) {
                    if (!is_array($ent)) {
                        continue;
                    }
                    $kEnt = (string) ($ent['kodeEntitas'] ?? '');
                    $entName = trim((string) ($ent['namaEntitas'] ?? ''));
                    $entAddr = trim((string) ($ent['alamatEntitas'] ?? ''));
                    $entId = preg_replace('/\D/', '', (string) ($ent['nomorIdentitas'] ?? ''));

                    $isPpjk = $kEnt === '4';
                    $hasPlaceholderCompany = stripos($entName, 'GENIE LOGIST') !== false
                        || strcasecmp($entName, 'PT Agung Trans Logistics') === 0
                        || in_array($entId, ['012345678012000', '012345678012000000000'], true)
                        || in_array($entAddr, $placeholderAddresses, true);

                    if ($isPpjk || $hasPlaceholderCompany) {
                        if ($isPpjk || stripos($entName, 'GENIE LOGIST') !== false || strcasecmp($entName, 'PT Agung Trans Logistics') === 0 || $entName === '') {
                            if ($entName !== self::OFFICIAL_NAME) {
                                $ent['namaEntitas'] = self::OFFICIAL_NAME;
                                $changedPayload = true;
                            }
                        }
                        if ($isPpjk || in_array($entId, ['012345678012000', '012345678012000000000', ''], true)) {
                            $ent['kodeJenisIdentitas'] = '6';
                            $ent['nomorIdentitas'] = self::OFFICIAL_NITKU;
                            $changedPayload = true;
                        }
                        if ($isPpjk || in_array($entAddr, $placeholderAddresses, true) || $entAddr === '') {
                            $ent['alamatEntitas'] = self::OFFICIAL_ADDRESS;
                            $changedPayload = true;
                        }
                    }
                }
                unset($ent);

                if ($changedPayload) {
                    $updates['raw_payload'] = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }

            if (!empty($updates)) {
                $updates['updated_at'] = now();
                DB::table('ceisa_documents')->where('id', $doc->id)->update($updates);
            }
        }
    }

    protected function replacePlaceholders(string $value): string
    {
        return str_ireplace(
            [
                'PT GENIE LOGISTIK INDONESIA',
                'PT GENIE Logistik Indonesia',
                'PT Forwarding Logistics',
                'PT AGUNG TRANS LOGISTICS',
                'PT Agung Trans Logistics',
                'GENIE Logistics',
                'GENIE Support CS',
                'genie-logistics.co.id',
                'genie-logistics.id',
                'genie-logistics.test',
                '012345678012000000000',
                '012345678012000',
                '01.234.567.8-012.000',
                '03.882.910.4-041.000',
                'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara',
                'Jl. Enggano Raya No. 45, Tanjung Priok, Jakarta Utara 14310',
                'Jl. Trembesi No.Blok D, Pademangan Tim., Kec. Pademangan, Jakarta Utara, DKI Jakarta 14410, Indonesia',
                "Bank Mandiri Cabang Tanjung Perak: 141-00-9876543-2\nBank BCA KCP Surabaya: 010-8899-771\nAtas Nama: PT GENIE LOGISTIK INDONESIA",
                'Bank Mandiri: 141-00-9876543-2 a/n PT GENIE LOGISTIK INDONESIA',
                'Bank Mandiri: 141-00-9876543-2 a/n PT Agung Trans Solusindo',
            ],
            [
                self::OFFICIAL_NAME,
                self::OFFICIAL_NAME,
                self::OFFICIAL_NAME,
                self::OFFICIAL_NAME,
                self::OFFICIAL_NAME,
                self::OFFICIAL_NAME,
                'PT Agung Trans Solusindo CS',
                'agungtranssolusindo.com',
                'agungtranssolusindo.com',
                'agungtranssolusindo.com',
                self::OFFICIAL_NITKU,
                self::OFFICIAL_NPWP,
                self::OFFICIAL_NPWP,
                self::OFFICIAL_NPWP,
                self::OFFICIAL_ADDRESS,
                self::OFFICIAL_ADDRESS,
                self::OFFICIAL_ADDRESS,
                "Bank Central Asia (BCA): 288-8805-333\nBank Mandiri: 118-00156-94481\nAtas Nama: PT Agung Trans Solusindo",
                'BCA: 288-8805-333 | Mandiri: 118-00156-94481 a/n PT Agung Trans Solusindo',
                'BCA: 288-8805-333 | Mandiri: 118-00156-94481 a/n PT Agung Trans Solusindo',
            ],
            $value
        );
    }
};
