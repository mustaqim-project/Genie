<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Katalog terpusat seluruh parameter bisnis & integrasi GENIE ERP
 * yang diseed oleh SystemSettingSeeder dan diedit melalui Pengaturan Sistem.
 */
class SystemParameterCatalog
{
    /**
     * Daftar definisi lengkap seluruh parameter inti (11 entri SystemSettingSeeder).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'key' => 'ceisa_mock_manifest_inward',
                'group' => 'ceisa',
                'title' => '1. Simulasi Manifes BC 1.1 Inward (CEISA)',
                'description' => 'Parameter manifest kedatangan kapal (BC 1.1 Inward) untuk simulasi gateway CEISA 4.0 DJBC',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'nomor_bc11_default', 'label' => 'Nomor BC 1.1 Default', 'type' => 'text'],
                    ['name' => 'nama_kapal', 'label' => 'Nama Kapal', 'type' => 'text'],
                    ['name' => 'voyage_no', 'label' => 'Nomor Voyage', 'type' => 'text'],
                    ['name' => 'pelabuhan_muat', 'label' => 'Pelabuhan Muat (Kode UN/LOCODE)', 'type' => 'text'],
                    ['name' => 'pelabuhan_bongkar', 'label' => 'Pelabuhan Bongkar (Kode UN/LOCODE)', 'type' => 'text'],
                    ['name' => 'pos_bc11', 'label' => 'Pos BC 1.1', 'type' => 'text'],
                    ['name' => 'subpos_bc11', 'label' => 'Subpos BC 1.1', 'type' => 'text'],
                    ['name' => 'subsubpos_bc11', 'label' => 'Sub-Subpos BC 1.1', 'type' => 'text'],
                    ['name' => 'jumlah_kemasan', 'label' => 'Jumlah Kemasan', 'type' => 'int'],
                    ['name' => 'jenis_kemasan', 'label' => 'Kode Jenis Kemasan', 'type' => 'text'],
                    ['name' => 'berat_bruto', 'label' => 'Berat Bruto Default (Kg)', 'type' => 'float'],
                ],
                'value' => [
                    'nomor_bc11_default' => '001294',
                    'nama_kapal' => 'EVER GIVEN',
                    'voyage_no' => 'V-2026-N',
                    'pelabuhan_muat' => 'CNSHA',
                    'pelabuhan_bongkar' => 'IDTPP',
                    'pos_bc11' => '0001',
                    'subpos_bc11' => '0000',
                    'subsubpos_bc11' => '0000',
                    'jumlah_kemasan' => 1200,
                    'jenis_kemasan' => 'PK',
                    'berat_bruto' => 24500.0,
                ],
            ],
            [
                'key' => 'ceisa_mock_tps_gate_out',
                'group' => 'ceisa',
                'title' => '2. Simulasi TPS Online Gate Out',
                'description' => 'Parameter respon simulasi penarikan status Gate Out dari sistem TPS Online Pelabuhan',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'status_gate', 'label' => 'Status Gate Default', 'type' => 'text'],
                    ['name' => 'nama_tps', 'label' => 'Nama TPS / Terminal', 'type' => 'text'],
                    ['name' => 'lokasi_tps', 'label' => 'Kode Lokasi TPS', 'type' => 'text'],
                    ['name' => 'nomor_truk', 'label' => 'Nomor Polisi Truk Default', 'type' => 'text'],
                    ['name' => 'keterangan', 'label' => 'Keterangan Gate Out', 'type' => 'textarea', 'full' => true],
                ],
                'value' => [
                    'status_gate' => 'GATE_OUT',
                    'nama_tps' => 'KOJA CONTAINER TERMINAL',
                    'lokasi_tps' => 'IDTPP01',
                    'nomor_truk' => 'B 9812 UIK',
                    'keterangan' => 'Peti kemas telah keluar dari pintu gerbang utama TPS',
                ],
            ],
            [
                'key' => 'ceisa_mock_response_template',
                'group' => 'ceisa',
                'title' => '3. Template Respon & Penjaluran CEISA 4.0',
                'description' => 'Template dan parameter kode respon simulasi penjaluran pabean CEISA 4.0',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'kode_status_default', 'label' => 'Kode Status Default', 'type' => 'text'],
                    ['name' => 'id_header_prefix', 'label' => 'Prefix ID Header Simulasi', 'type' => 'text'],
                    ['name' => 'keterangan_status', 'label' => 'Keterangan Status Default', 'type' => 'textarea', 'full' => true],
                    ['name' => 'auto_generate_sppb', 'label' => 'Otomatis Terbitkan Respon SPPB / NPE pada Simulasi', 'type' => 'bool', 'full' => true],
                ],
                'value' => [
                    'kode_status_default' => '200',
                    'keterangan_status' => 'Dokumen terdaftar dan telah masuk dalam sistem penjaluran DJBC',
                    'id_header_prefix' => 'fbb63046',
                    'auto_generate_sppb' => true,
                ],
            ],
            [
                'key' => 'accounting_initial_balance_config',
                'group' => 'accounting',
                'title' => '4. Neraca Saldo Awal Akuntansi',
                'description' => 'Alokasi saldo awal akun kas, bank operasional, dan ekuitas modal disetor',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'bca_balance', 'label' => 'Saldo Awal Bank BCA (IDR)', 'type' => 'int'],
                    ['name' => 'bca_coa', 'label' => 'Kode Akun COA Bank BCA', 'type' => 'text'],
                    ['name' => 'mandiri_balance', 'label' => 'Saldo Awal Bank Mandiri (IDR)', 'type' => 'int'],
                    ['name' => 'mandiri_coa', 'label' => 'Kode Akun COA Bank Mandiri', 'type' => 'text'],
                    ['name' => 'kas_kecil_balance', 'label' => 'Saldo Awal Kas Kecil (IDR)', 'type' => 'int'],
                    ['name' => 'kas_kecil_coa', 'label' => 'Kode Akun COA Kas Kecil', 'type' => 'text'],
                    ['name' => 'equity_coa', 'label' => 'Kode Akun COA Ekuitas / Modal', 'type' => 'text'],
                    ['name' => 'description', 'label' => 'Memo / Keterangan Jurnal Saldo Awal', 'type' => 'textarea', 'full' => true],
                ],
                'value' => [
                    'bca_balance' => 450000000,
                    'mandiri_balance' => 380000000,
                    'kas_kecil_balance' => 20000000,
                    'bca_coa' => '1110-01',
                    'mandiri_coa' => '1110-02',
                    'kas_kecil_coa' => '1100-01',
                    'equity_coa' => '3100-01',
                    'description' => 'Modal Disetor Awal Pendirian PT Agung Trans Solusindo',
                ],
            ],
            [
                'key' => 'demurrage_threshold_config',
                'group' => 'shipment',
                'title' => '5. Ambang Peringatan Dini Demurrage Kontainer',
                'description' => 'Ambang batas hari peringatan dini demurrage peti kemas dan biaya pinalti',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'alert_days', 'label' => 'Hari Peringatan Sebelum Batas (pisahkan koma)', 'type' => 'int_list', 'help' => 'Contoh: 3, 2, 1 untuk H-3, H-2, H-1 sebelum jatuh tempo.'],
                    ['name' => 'default_free_time_days', 'label' => 'Default Free Time Kontainer (Hari)', 'type' => 'int'],
                    ['name' => 'daily_penalty_rate_20ft', 'label' => 'Tarif Pinalti Harian 20ft (IDR)', 'type' => 'int'],
                    ['name' => 'daily_penalty_rate_40ft', 'label' => 'Tarif Pinalti Harian 40ft (IDR)', 'type' => 'int'],
                    ['name' => 'notify_email_pic', 'label' => 'Kirim Notifikasi Email ke PIC Internal', 'type' => 'bool'],
                    ['name' => 'notify_wa_client', 'label' => 'Kirim Peringatan WhatsApp ke Klien', 'type' => 'bool'],
                ],
                'value' => [
                    'alert_days' => [3, 2, 1],
                    'default_free_time_days' => 7,
                    'daily_penalty_rate_20ft' => 450000,
                    'daily_penalty_rate_40ft' => 750000,
                    'notify_email_pic' => true,
                    'notify_wa_client' => true,
                ],
            ],
            [
                'key' => 'shipment_tariff_estimates',
                'group' => 'shipment',
                'title' => '8. Estimasi Biaya Pengapalan, Pabean & Buffer Escrow',
                'description' => 'Nilai estimasi standar pungutan negara (PNBP) dan jasa verifikasi pabean',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'pnbp_import_standard', 'label' => 'Estimasi PNBP Impor Standar (IDR)', 'type' => 'int'],
                    ['name' => 'pnbp_export_standard', 'label' => 'Estimasi PNBP Ekspor Standar (IDR)', 'type' => 'int'],
                    ['name' => 'survey_behandle_standard', 'label' => 'Estimasi Biaya Survey / Behandle (IDR)', 'type' => 'int'],
                    ['name' => 'do_release_admin_fee', 'label' => 'Biaya Admin Rilis DO Standar (IDR)', 'type' => 'int'],
                    ['name' => 'minimum_escrow_buffer', 'label' => 'Batas Minimum Buffer Escrow Talangan (IDR)', 'type' => 'int', 'help' => 'Pengajuan dana talangan di atas nominal ini memerlukan deposit/pembayaran lunas terlebih dahulu.'],
                ],
                'value' => [
                    'pnbp_import_standard' => 250000,
                    'pnbp_export_standard' => 100000,
                    'survey_behandle_standard' => 750000,
                    'do_release_admin_fee' => 350000,
                    'minimum_escrow_buffer' => 5000000,
                ],
            ],
            [
                'key' => 'tax_pph21_parameters',
                'group' => 'tax',
                'title' => '6. Tarif Progresif PPh 21 Pasal 17 & Biaya Jabatan (DJP)',
                'description' => 'Lapisan tarif progresif PPh 21 UU HPP dan ketentuan biaya jabatan DJP',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'brackets', 'label' => 'Lapisan Tarif Progresif PKP Tahunan (Pasal 17)', 'type' => 'pph21_brackets', 'full' => true],
                    ['name' => 'biaya_jabatan_rate', 'label' => 'Persentase Biaya Jabatan (Desimal, mis. 0.05 = 5%)', 'type' => 'float'],
                    ['name' => 'max_biaya_jabatan_tahunan', 'label' => 'Maksimal Biaya Jabatan Tahunan (IDR)', 'type' => 'int'],
                    ['name' => 'max_biaya_jabatan_bulanan', 'label' => 'Maksimal Biaya Jabatan Bulanan (IDR)', 'type' => 'int'],
                ],
                'value' => [
                    'brackets' => [
                        ['max' => 60000000, 'rate' => 0.05],
                        ['max' => 250000000, 'rate' => 0.15],
                        ['max' => 500000000, 'rate' => 0.25],
                        ['max' => 5000000000, 'rate' => 0.30],
                        ['max' => null, 'rate' => 0.35],
                    ],
                    'biaya_jabatan_rate' => 0.05,
                    'max_biaya_jabatan_tahunan' => 6000000,
                    'max_biaya_jabatan_bulanan' => 500000,
                ],
            ],
            [
                'key' => 'tax_ptkp_rules',
                'group' => 'tax',
                'title' => '7. Tabel Nilai PTKP Tahunan (PPh 21)',
                'description' => 'Tabel batas penghasilan tidak kena pajak tahunan berdasarkan status perkawinan',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'TK/0', 'label' => 'TK/0 (Tidak Kawin, 0 Tanggungan)', 'type' => 'int'],
                    ['name' => 'TK/1', 'label' => 'TK/1 (Tidak Kawin, 1 Tanggungan)', 'type' => 'int'],
                    ['name' => 'TK/2', 'label' => 'TK/2 (Tidak Kawin, 2 Tanggungan)', 'type' => 'int'],
                    ['name' => 'TK/3', 'label' => 'TK/3 (Tidak Kawin, 3 Tanggungan)', 'type' => 'int'],
                    ['name' => 'K/0', 'label' => 'K/0 (Kawin, 0 Tanggungan)', 'type' => 'int'],
                    ['name' => 'K/1', 'label' => 'K/1 (Kawin, 1 Tanggungan)', 'type' => 'int'],
                    ['name' => 'K/2', 'label' => 'K/2 (Kawin, 2 Tanggungan)', 'type' => 'int'],
                    ['name' => 'K/3', 'label' => 'K/3 (Kawin, 3 Tanggungan)', 'type' => 'int'],
                    ['name' => 'tanggungan_tambahan', 'label' => 'Tambahan per Tanggungan (IDR)', 'type' => 'int'],
                ],
                'value' => [
                    'TK/0' => 54000000,
                    'TK/1' => 58500000,
                    'TK/2' => 63000000,
                    'TK/3' => 67500000,
                    'K/0' => 58500000,
                    'K/1' => 63000000,
                    'K/2' => 67500000,
                    'K/3' => 72000000,
                    'tanggungan_tambahan' => 4500000,
                ],
            ],
            [
                'key' => 'whatsapp_meta_config',
                'group' => 'crm',
                'title' => '9. Parameter Integrasi WhatsApp Business API (Meta Cloud)',
                'description' => 'Kredensial dan endpoint Meta WhatsApp Cloud API v19.0',
                'superadmin_only' => true,
                'fields' => [
                    ['name' => 'api_version', 'label' => 'Versi Graph API', 'type' => 'text'],
                    ['name' => 'base_url', 'label' => 'Base URL Meta Graph API', 'type' => 'url'],
                    ['name' => 'phone_number_id', 'label' => 'Phone Number ID', 'type' => 'text'],
                    ['name' => 'waba_id', 'label' => 'WABA ID', 'type' => 'text'],
                    ['name' => 'default_sender_name', 'label' => 'Nama Pengirim Default', 'type' => 'text'],
                    ['name' => 'webhook_verify_token', 'label' => 'Webhook Verify Token (Rahasia)', 'type' => 'secret', 'help' => 'Kosongkan jika tidak ingin mengubah token verifikasi webhook yang tersimpan.'],
                ],
                'value' => [
                    'api_version' => 'v19.0',
                    'base_url' => 'https://graph.facebook.com',
                    'phone_number_id' => '100987654321098',
                    'waba_id' => 'WABA-ID-99218274',
                    'webhook_verify_token' => 'GENIE_WHATSAPP_SECURE_TOKEN_2026',
                    'default_sender_name' => 'PT Agung Trans Solusindo CS',
                ],
            ],
            [
                'key' => 'company_profile',
                'group' => 'company',
                'title' => '10. Profil Perusahaan & Legalitas PPJK',
                'description' => 'Identitas resmi perusahaan, legalitas PPJK, NPWP, dan kontak operasional',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama Resmi Perusahaan', 'type' => 'text'],
                    ['name' => 'brand_name', 'label' => 'Nama Brand / Sistem', 'type' => 'text'],
                    ['name' => 'npwp', 'label' => 'NPWP Perusahaan (15/16 Digit)', 'type' => 'text'],
                    ['name' => 'nib', 'label' => 'Nomor Induk Berusaha (NIB)', 'type' => 'text'],
                    ['name' => 'ppjk_license_no', 'label' => 'Nomor Izin / SKEP PPJK', 'type' => 'text'],
                    ['name' => 'kode_kantor_default', 'label' => 'Kode Kantor Pabean Default', 'type' => 'text'],
                    ['name' => 'phone', 'label' => 'Nomor Telepon Operasional', 'type' => 'text'],
                    ['name' => 'email', 'label' => 'Email Operasional Resmi', 'type' => 'text'],
                    ['name' => 'address', 'label' => 'Alamat Resmi Perusahaan', 'type' => 'textarea', 'full' => true],
                ],
                'value' => [
                    'name' => 'PT Agung Trans Solusindo',
                    'brand_name' => 'GENIE ERP',
                    'address' => 'THE MANSION TOWER FONTANA LT.30 UNIT BF-30BI JL TREMBESI BANDAR BARU KOMPLEK KEMAYORAN D4 RT. 000 RW. 000, PADEMANGAN TIMUR, PADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA',
                    'phone' => '02138882136',
                    'email' => 'admin@agungtranssolusindo.com',
                    'npwp' => '0905566048034000',
                    'nib' => '9120001234567',
                    'ppjk_license_no' => 'KEP-456/BC.01/2024',
                    'kode_kantor_default' => '040300',
                ],
            ],
            [
                'key' => 'template_do_request',
                'group' => 'template',
                'title' => '11. Template Surat Permohonan Rilis Delivery Order (DO) Pelayaran',
                'description' => 'Template kop, perihal, dan kalimat surat resmi permohonan rilis DO pelayaran',
                'superadmin_only' => false,
                'fields' => [
                    ['name' => 'company_name', 'label' => 'Nama Kop Perusahaan', 'type' => 'text'],
                    ['name' => 'letter_prefix', 'label' => 'Prefix Nomor Surat DO', 'type' => 'text'],
                    ['name' => 'company_subtitle', 'label' => 'Subtitle Kop (Bidang Usaha, Alamat, Telp, Email, NPWP)', 'type' => 'textarea', 'full' => true],
                    ['name' => 'lampiran', 'label' => 'Keterangan Lampiran Header', 'type' => 'text'],
                    ['name' => 'perihal', 'label' => 'Perihal Surat', 'type' => 'text'],
                    ['name' => 'salam_pembuka', 'label' => 'Salam Pembuka', 'type' => 'text'],
                    ['name' => 'signer_name', 'label' => 'Nama Penandatangan', 'type' => 'text'],
                    ['name' => 'signer_title', 'label' => 'Jabatan Penandatangan', 'type' => 'text'],
                    ['name' => 'paragraf_pembuka', 'label' => 'Paragraf Pembuka Surat', 'type' => 'textarea', 'full' => true],
                    ['name' => 'lampiran_items', 'label' => 'Butir Dokumen Lampiran Pendukung (1 Baris = 1 Butir)', 'type' => 'lines', 'full' => true, 'help' => 'Setiap baris akan menjadi daftar butir bernomor pada surat permohonan rilis DO.'],
                    ['name' => 'instruksi_rilis', 'label' => 'Instruksi Rilis & Email Tujuan DO', 'type' => 'textarea', 'full' => true],
                    ['name' => 'paragraf_penutup', 'label' => 'Paragraf Penutup Surat', 'type' => 'textarea', 'full' => true],
                ],
                'value' => [
                    'company_name' => 'PT Agung Trans Solusindo',
                    'company_subtitle' => "International Freight Forwarder & Customs Brokerage (PPJK)\nTHE MANSION TOWER FONTANA LT.30 UNIT BF-30BI JL TREMBESI BANDAR BARU KOMPLEK KEMAYORAN D4 RT. 000 RW. 000, PADEMANGAN TIMUR, PADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA | Telp: 02138882136\nEmail: do@agungtranssolusindo.com | NPWP: 0905566048034000",
                    'letter_prefix' => 'ATS/DO-REQ',
                    'lampiran' => 'Copy Bill of Lading & Bukti Pembayaran Resmi',
                    'perihal' => 'Permohonan Penerbitan dan Rilis Delivery Order (DO) Online',
                    'salam_pembuka' => 'Dengan hormat,',
                    'paragraf_pembuka' => 'Sehubungan dengan kedatangan sarana pengangkut kargo impor di Pelabuhan Tanjung Priok, bersama ini kami bertindak atas kuasa pemilik barang (Consignee) mengajukan permohonan penerbitan dan rilis berkas Delivery Order (DO) atas pengiriman dengan rincian data sebagai berikut:',
                    'lampiran_items' => [
                        'Salinan (Copy) Bill of Lading (B/L) yang telah di-endorse sah oleh importir.',
                        'Bukti transfer pelunasan biaya lokal pelayaran (Ocean Freight, THC, DO Admin Fee).',
                        'Surat Kuasa Pengurusan DO dari Consignee kepada perusahaan kami.',
                    ],
                    'instruksi_rilis' => 'Mohon berkas Delivery Order (DO) tersebut dapat segera dirilis melalui sistem DO Online / portal pelayaran atau dikirimkan ke alamat email operasional kami: do@agungtranssolusindo.com.',
                    'paragraf_penutup' => 'Demikian surat permohonan ini kami sampaikan. Atas kerja sama dan bantuan yang diberikan, kami ucapkan terima kasih.',
                    'signer_name' => 'RENDI SAPUTRA',
                    'signer_title' => 'Head of Shipping Line & DO Clearance',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::all() as $entry) {
            if ($entry['key'] === $key) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    /**
     * Konversi input form terstruktur menjadi array/nilai terketik aman sesuai definisi parameter.
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed>
     */
    public static function normalizeFields(string $key, array $submitted, mixed $existingValue = null): array
    {
        $def = self::find($key);
        if (!$def) {
            return $submitted;
        }

        $defaults = is_array($def['value'] ?? null) ? $def['value'] : [];
        $existing = is_array($existingValue) ? $existingValue : $defaults;
        $normalized = [];

        foreach ($def['fields'] ?? [] as $field) {
            $name = (string) $field['name'];
            $type = (string) ($field['type'] ?? 'text');
            $raw = $submitted[$name] ?? ($existing[$name] ?? ($defaults[$name] ?? null));

            $normalized[$name] = match ($type) {
                'int' => (int) ($raw === '' || $raw === null ? 0 : $raw),
                'float' => (float) str_replace(',', '.', (string) ($raw === '' || $raw === null ? 0 : $raw)),
                'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
                'int_list' => self::parseIntList($raw, is_array($defaults[$name] ?? null) ? $defaults[$name] : []),
                'lines' => self::parseLines($raw),
                'pph21_brackets' => self::normalizeBrackets($raw, is_array($defaults[$name] ?? null) ? $defaults[$name] : []),
                'secret' => self::preserveOrReplaceSecret($raw, (string) ($existing[$name] ?? ($defaults[$name] ?? ''))),
                default => trim((string) ($raw ?? '')),
            };
        }

        // Pertahankan sub-kunci tambahan pada existing (mis. api_token pada whatsapp_meta_config)
        foreach ($existing as $extraKey => $extraVal) {
            if (!array_key_exists($extraKey, $normalized)) {
                $normalized[$extraKey] = $extraVal;
            }
        }

        return $normalized;
    }

    /**
     * Siapkan salinan aman untuk dirender ke DOM (menghilangkan nilai rahasia plaintext).
     *
     * @return array<string, mixed>
     */
    public static function sanitizeForView(string $key, mixed $value): array
    {
        $def = self::find($key);
        $defaults = is_array($def['value'] ?? null) ? $def['value'] : [];
        $arr = is_array($value) ? array_replace_recursive($defaults, $value) : $defaults;

        foreach ($def['fields'] ?? [] as $field) {
            if (($field['type'] ?? '') === 'secret') {
                $name = (string) $field['name'];
                $arr['_has_' . $name] = !empty($arr[$name]);
                $arr[$name] = '';
            }
        }

        if ($key === 'whatsapp_meta_config') {
            $arr['_has_api_token'] = !empty($arr['api_token']);
            unset($arr['api_token']);
        }

        return $arr;
    }

    /**
     * @param  array<int, int>  $fallback
     * @return array<int, int>
     */
    private static function parseIntList(mixed $raw, array $fallback): array
    {
        if (is_array($raw)) {
            $items = array_map(fn ($v) => (int) $v, array_filter($raw, fn ($v) => $v !== '' && $v !== null));
            return $items !== [] ? array_values($items) : $fallback;
        }

        $parts = preg_split('/[\s,;]+/', trim((string) ($raw ?? ''))) ?: [];
        $ints = [];
        foreach ($parts as $part) {
            if ($part !== '' && is_numeric($part)) {
                $ints[] = (int) $part;
            }
        }

        return $ints !== [] ? array_values(array_unique($ints)) : $fallback;
    }

    /**
     * @return array<int, string>
     */
    private static function parseLines(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw), fn ($v) => $v !== ''));
        }

        $lines = preg_split('/\r\n|\r|\n/', (string) ($raw ?? '')) ?: [];

        return array_values(array_filter(array_map('trim', $lines), fn ($v) => $v !== ''));
    }

    /**
     * @param  array<int, array<string, mixed>>  $fallback
     * @return array<int, array{max: int|float|null, rate: float}>
     */
    private static function normalizeBrackets(mixed $raw, array $fallback): array
    {
        if (!is_array($raw)) {
            return $fallback;
        }

        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $maxRaw = trim((string) ($row['max'] ?? ''));
            $rateRaw = str_replace(',', '.', trim((string) ($row['rate'] ?? '')));
            if ($rateRaw === '' && $maxRaw === '') {
                continue;
            }
            $maxVal = ($maxRaw === '' || strtolower($maxRaw) === 'null') ? null : (int) round((float) $maxRaw);
            $out[] = [
                'max' => $maxVal,
                'rate' => (float) ($rateRaw === '' ? 0.0 : $rateRaw),
            ];
        }

        return $out !== [] ? $out : $fallback;
    }

    private static function preserveOrReplaceSecret(mixed $raw, string $existingSecret): string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '' || preg_match('/^[*•]+/', $trimmed)) {
            return $existingSecret;
        }

        return $trimmed;
    }
}
