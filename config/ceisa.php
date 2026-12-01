<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Profil Perusahaan Terdaftar CEISA 4.0
    |--------------------------------------------------------------------------
    */
    'company' => [
        'name' => env('COMPANY_NAME', 'PT AGUNG TRANS SOLUSINDO'),
        'nib' => env('COMPANY_NIB', '9120009876543'),
        'npwp' => env('COMPANY_NPWP', '012345678012000'),
        'address' => env('COMPANY_ADDRESS', 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara'),
        'default_kode_kantor' => env('COMPANY_KODE_KANTOR', '040300'),
        'id_perusahaan' => env('COMPANY_ID_PERUSAHAAN', '012345'),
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
        'mock_mode' => env('CEISA_MOCK_MODE', true),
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
    | Referensi Kode Kantor Pabean Utama DJBC
    |--------------------------------------------------------------------------
    */
    'kantor_pabean' => [
        '040300' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
        '050100' => 'KPU Bea dan Cukai Tipe A Tanjung Perak',
        '010700' => 'KPU Bea dan Cukai Tipe C Soekarno-Hatta',
        '020400' => 'KPPBC TMP Belawan',
        '060100' => 'KPPBC TMP Tanjung Emas Semarang',
        '070100' => 'KPPBC TMP Ngurah Rai Bali',
        '100100' => 'KPPBC TMP B Makassar',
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
            '380' => 'Commercial Invoice',
            '465' => 'Letter of Credit (L/C)',
            '704' => 'Master Bill of Lading (Master B/L)',
            '705' => 'Bill of Lading (House B/L)',
            '740' => 'Air Waybill (House AWB)',
            '741' => 'Master Air Waybill (Master AWB)',
            '810' => 'Persetujuan Impor / Ekspor (PI/PE)',
            '814' => 'Laporan Surveyor (LS)',
            '860' => 'E-Certificate of Origin (E-CO)',
            '861' => 'Certificate of Origin (COO / SKA)',
            '911' => 'Surat Keputusan Fasilitas / Pembebasan',
            '943' => 'KH-5 / Izin Karantina Hewan',
            '944' => 'KH-7 / Izin Karantina Hewan',
            '951' => 'Health Certificate (HC)',
            '999' => 'Dokumen Pelengkap Lainnya',
        ],
    ],
];
