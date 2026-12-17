<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Profil Perusahaan Terdaftar CEISA 4.0
    |--------------------------------------------------------------------------
    */
    'company' => [
        'name' => env('COMPANY_NAME', 'PT Agung Trans Solusindo'),
        'nib' => env('COMPANY_NIB', '9120009876543'),
        'npwp' => env('COMPANY_NPWP', '0905566048034000'),
        'address' => env('COMPANY_ADDRESS', 'THE MANSION TOWER FONTANA LT.30 UNIT BF-30BI JL TREMBESI BANDAR BARU KOMPLEK KEMAYORAN D4 RT. 000 RW. 000, PADEMANGAN TIMUR, PADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA'),
        'default_kode_kantor' => env('COMPANY_KODE_KANTOR', '040300'),
        'id_perusahaan' => env('COMPANY_ID_PERUSAHAAN', '012345'),
    ],

    'nomor_aju' => [
        'continuous_start_date' => env('CEISA_AJU_CONTINUOUS_START_DATE', '20261218'),
        'continuous_start_seq' => (int) env('CEISA_AJU_CONTINUOUS_START_SEQ', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Gateway & Keamanan CEISA 4.0 DJBC
    |--------------------------------------------------------------------------
    */
    'api' => [
        'env' => env('CEISA_ENV', 'sandbox'),
        'base_url' => env('CEISA_BASE_URL', 'https://apis-gw.beacukai.go.id/v2/openapi'),
        'auth_url' => env('CEISA_AUTH_URL', 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login'),
        'refresh_token_url' => env('CEISA_REFRESH_TOKEN_URL', 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/update-token'),
        'username' => env('CEISA_USERNAME', ''),
        'password' => env('CEISA_PASSWORD', null),
        'api_key' => env('CEISA_API_KEY', null),
        'internal_api_key' => env('CEISA_INTERNAL_API_KEY', null),
        'internal_api_permissions' => ['document.view'],
        'h2h_api_key' => env('CEISA_H2H_API_KEY', ''),
        'h2h_api_permissions' => ['document.view'],
        'application_id' => env('CEISA_APPLICATION_ID', ''),
        'whatsapp_no' => env('CEISA_WHATSAPP_NO', ''),
        'webhook_secret' => env('CEISA_WEBHOOK_SECRET', ''),
        'webhook_allow_query_token' => env('CEISA_WEBHOOK_ALLOW_QUERY_TOKEN', env('APP_ENV', 'local') !== 'production'),
        'mock_mode' => env('CEISA_MOCK_MODE', env('APP_ENV', 'local') !== 'production'),
        'read_only' => env('CEISA_READ_ONLY', true),
        'timeout' => 30, // detik
        'token_cache_ttl' => 240, // 4 menit (token berlaku ~5 menit)
    ],

    /*
    |--------------------------------------------------------------------------
    | Endpoint Layanan CEISA 4.0 Open API v2
    |--------------------------------------------------------------------------
    */
    'endpoints' => [
        'auth' => '/user/login',
        'refresh_token' => '/user/update-token',
        'kirim_dokumen' => '/document',
        'check_schema' => '/document/check',
        'status_dokumen' => '/status', // GET /status/{nomorAju}
        'upload_dokumen' => '/file/dokumen',
        'upload_barang' => '/file/barang',
        'upload_dokap_npd' => '/file/upload-dokap-npd',
        'download_respon' => '/download-respon',
        'respon_billing' => '/respon/billing',
        'cetak_pdf' => '/respon/pdf',
        'cetak_formulir' => '/respon/cetak-formulir',
        'generate_pungutan' => '/generate-pungutan',
        'kurs' => '/kurs',            // GET /kurs/{kodeValuta}
        'tarif_hs' => '/tarif-hs',    // GET /tarif-hs
        'manifes_bc11' => '/manifes-bc11',
        'referensi_pelabuhan_dn' => '/referensi/pelabuhan-dalam-negeri',
        'referensi_pelabuhan_ln' => '/referensi/pelabuhan-luar-negeri',
        'referensi_satuan' => '/referensi/satuan-barang',
        'referensi_tps' => '/referensi/tps-gudang',
    ],

    /*
    |--------------------------------------------------------------------------
    | Referensi Kode Kantor Pabean Resmi DJBC (CEISA 4.0)
    |--------------------------------------------------------------------------
    */
    'kantor_pabean' => [
        '010100' => 'KPPBC TMP B Kuala Namu',
        '010700' => 'KPPBC TMP Belawan',
        '010800' => 'KPPBC TMP B Medan',
        '011500' => 'KPPBC TMP B Teluk Bayur',
        '020100' => 'KPPBC TMP B Tanjung Balai Karimun',
        '020400' => 'KPU Bea dan Cukai Tipe B Batam',
        '020500' => 'KPPBC TMP B Tanjung Pinang',
        '020900' => 'KPPBC TMP B Dumai',
        '021200' => 'KPPBC TMP B Pekanbaru',
        '030100' => 'KPPBC TMP B Palembang',
        '030500' => 'KPPBC TMP C Tanjung Pandan',
        '030600' => 'KPPBC TMP B Jambi',
        '030700' => 'KPPBC TMP B Bandar Lampung',
        '040300' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
        '040400' => 'KPPBC TMP A Jakarta',
        '040600' => 'KPPBC TMP C Kantor Pos Pasar Baru',
        '050100' => 'KPU Bea dan Cukai Tipe C Soekarno-Hatta',
        '050300' => 'KPPBC TMP A Bogor',
        '050400' => 'KPPBC TMP Merak',
        '050500' => 'KPPBC TMP A Bandung',
        '050600' => 'KPPBC TMP C Tasikmalaya',
        '050700' => 'KPPBC TMP C Cirebon',
        '050800' => 'KPPBC TMP A Purwakarta',
        '050900' => 'KPPBC TMP A Bekasi',
        '051000' => 'KPPBC TMP Cikarang',
        '060100' => 'KPPBC TMP Tanjung Emas',
        '060400' => 'KPPBC TMP C Cilacap',
        '060600' => 'KPPBC TMP B Surakarta',
        '060700' => 'KPPBC TMP B Yogyakarta',
        '070100' => 'KPPBC TMP Tanjung Perak',
        '070300' => 'KPPBC TMP B Gresik',
        '070500' => 'KPPBC TMP Juanda',
        '070600' => 'KPPBC TMC Malang',
        '071300' => 'KPPBC TMP A Pasuruan',
        '071500' => 'KPPBC TMP B Sidoarjo',
        '080100' => 'KPPBC TMP Ngurah Rai',
        '080200' => 'KPPBC TMP A Denpasar',
        '080300' => 'KPPBC TMP C Mataram',
        '090100' => 'KPPBC TMP B Pontianak',
        '090200' => 'KPPBC TMP C Entikong',
        '100100' => 'KPPBC TMP B Banjarmasin',
        '100300' => 'KPPBC TMP B Balikpapan',
        '100500' => 'KPPBC TMP B Samarinda',
        '110100' => 'KPPBC TMP B Makassar',
        '111100' => 'KPPBC TMP C Bitung',
        '120100' => 'KPPBC TMP C Ambon',
        '120600' => 'KPPBC TMP C Jayapura',
        '130300' => 'KPPBC TMP C Sabang',
        '150300' => 'KPPBC TMP A Tangerang',
        '160200' => 'KPPBC TMP A Marunda',
    ],

    /*
    |--------------------------------------------------------------------------
    | Referensi Kodifikasi Kepabeanan Standar
    |--------------------------------------------------------------------------
    */
    'referensi' => [
        'jenis_dokumen' => [
            '20' => 'BC 2.0 - Pemberitahuan Impor Barang (PIB)',
            '30' => 'BC 3.0 - Pemberitahuan Ekspor Barang (PEB)',
        ],
        'kode_entitas' => [
            '1' => 'Importir',
            '2' => 'Eksportir',
            '3' => 'Pengusaha',
            '4' => 'PPJK',
            '5' => 'Pemasok',
            '6' => 'Pembeli',
            '7' => 'Pemilik Barang',
            '8' => 'Penerima',
            '9' => 'Pengirim',
            '10' => 'Penjual',
            '11' => 'Pemusatan',
            '12' => 'Penandatangan',
            '13' => 'Vendor',
            '21' => 'Pengangkut',
            '22' => 'Agen Pengangkut',
            '23' => 'Konsolidator',
        ],
        'jenis_identitas' => [
            '5' => 'NPWP 15 Digit',
            '6' => 'NPWP 16 Digit / NITKU',
            '4' => 'NPWP 12 Digit / Lainnya',
            '0' => 'Paspor / Registrasi Luar Negeri',
            '2' => 'Paspor',
            '3' => 'KTP / NIK',
        ],
        'cara_bayar' => [
            '1' => 'Biasa / Tunai',
            '2' => 'Berkala',
            '3' => 'Jaminan',
        ],
        'cara_angkut' => [
            '1' => 'Laut',
            '2' => 'Kereta Api',
            '3' => 'Darat',
            '4' => 'Udara',
            '5' => 'Pos',
            '6' => 'Multimoda',
            '7' => 'Instalasi / Pipa',
            '8' => 'Perairan',
            '9' => 'Lainnya',
        ],
        'dokumen_pelengkap' => [
            '111' => 'Bank Devisa Hasil Ekspor (DHE)',
            '217' => 'Packing List',
            '315' => 'Kontrak / Sales Contract',
            '325' => 'Proforma Invoice',
            '331' => 'Purchase Order (PO)',
            '380' => 'Commercial Invoice',
            '430' => 'Polis Asuransi Kargo (Marine Cargo Insurance)',
            '454' => 'Bukti Pembayaran / Telegraphic Transfer (T/T)',
            '465' => 'Letter of Credit (L/C)',
            '640' => 'Delivery Order (DO)',
            '704' => 'Master Bill of Lading (Master B/L)',
            '705' => 'Bill of Lading (House B/L)',
            '707' => 'Manifest / BC 1.1',
            '740' => 'Air Waybill (House AWB) / Shipping Instruction',
            '741' => 'Master Air Waybill (Master AWB)',
            '750' => 'Notice of Arrival (NOA)',
            '800' => 'Certificate of Analysis (COA)',
            '801' => 'Spesifikasi Barang / Technical Specification',
            '802' => 'Brosur / Katalog Produk',
            '803' => 'Material Safety Data Sheet (MSDS / SDS)',
            '804' => 'Certificate of Weight / Weight List',
            '805' => 'Certificate of Quality / Inspection (COQ)',
            '806' => 'Mill Test Certificate (MTC)',
            '807' => 'Fumigation Certificate',
            '810' => 'Persetujuan Impor / Ekspor (PI/PE)',
            '814' => 'Laporan Surveyor (LS)',
            '831' => 'Surat Izin Karantina (Barantan / Kementan)',
            '852' => 'Surat Keterangan Impor/Ekspor BPOM',
            '853' => 'Sertifikat Standar / SDPPI Postel / Kemenkes',
            '854' => 'Dokumen V-Legal / SVLK / FLEGT',
            '857' => 'Sertifikat SNI / LSPro',
            '860' => 'E-Certificate of Origin (E-CO)',
            '861' => 'Certificate of Origin (COO / SKA)',
            '862' => 'Phytosanitary Certificate',
            '880' => 'Laporan Surveyor Ekspor (LS)',
            '911' => 'Surat Keputusan Fasilitas / Pembebasan (SKEP)',
            '921' => 'Surat Kuasa Pengurusan Kepabeanan (PPJK)',
            '943' => 'KH-5 / Izin Karantina Hewan',
            '944' => 'KH-7 / Izin Karantina Hewan',
            '951' => 'Health Certificate (HC)',
            '952' => 'Halal Certificate (BPJPH)',
            '999' => 'Dokumen Pelengkap Lainnya',
        ],
    ],
];
