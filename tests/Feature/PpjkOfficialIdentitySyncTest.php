<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\SystemSetting;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use App\Services\DivisionMailService;
use App\Support\CompanyProfile;
use App\Support\SystemParameterCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PpjkOfficialIdentitySyncTest extends TestCase
{
    use RefreshDatabase;

    private const OFFICIAL_NAME = 'PT Agung Trans Solusindo';

    private const OFFICIAL_NPWP = '0905566048034000';

    private const OFFICIAL_NITKU = '0905566048034000000000';

    private const OFFICIAL_ADDRESS = 'THE MANSION TOWER FONTANA LT.30 UNIT BF-30BI JL TREMBESI BANDAR BARU KOMPLEK KEMAYORAN D4 RT. 000 RW. 000, PADEMANGAN TIMUR, PADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA';

    public function test_official_ppjk_identity_and_no_placeholder_company_branding_across_defaults(): void
    {
        $this->seed();
        DocumentTemplate::seedDefaults();

        $profile = CompanyProfile::get();
        $this->assertSame(self::OFFICIAL_NAME, $profile['name']);
        $this->assertSame(self::OFFICIAL_NPWP, $profile['npwp']);
        $this->assertSame(self::OFFICIAL_ADDRESS, $profile['address']);

        $this->assertSame(self::OFFICIAL_NAME, config('ceisa.company.name'));
        $this->assertSame(self::OFFICIAL_NPWP, config('ceisa.company.npwp'));
        $this->assertSame(self::OFFICIAL_ADDRESS, config('ceisa.company.address'));

        $bc20 = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'supplier_nama' => 'OVERSEAS EXPORTER',
            'supplier_negara' => 'CN',
            'nama_sarana_pengangkut' => 'MV TEST',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '38244000', 'uraian' => 'GOODS', 'fob' => 1000, 'netto' => 100]],
        ]);
        $ser20 = CeisaPayloadSerializer::serialize($bc20, '20');
        $ppjkEnt = collect($ser20['entitas'])->firstWhere('kodeEntitas', '4');

        $this->assertNotNull($ppjkEnt);
        $this->assertSame(self::OFFICIAL_NAME, $ppjkEnt['namaEntitas']);
        $this->assertSame('6', $ppjkEnt['kodeJenisIdentitas']);
        $this->assertSame(self::OFFICIAL_NITKU, $ppjkEnt['nomorIdentitas']);
        $this->assertSame(self::OFFICIAL_ADDRESS, $ppjkEnt['alamatEntitas']);

        $bc30 = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'buyer_nama' => 'OVERSEAS BUYER',
            'buyer_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV EXPORT',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'barang' => [['hs_code' => '15111000', 'uraian' => 'CPO', 'fob' => 1000, 'netto' => 100]],
        ]);
        $ser30 = CeisaPayloadSerializer::serialize($bc30, '30');
        $ekspEnt = collect($ser30['entitas'])->firstWhere('kodeEntitas', '2');
        $this->assertSame(self::OFFICIAL_NAME, $ekspEnt['namaEntitas']);
        $this->assertSame(self::OFFICIAL_NITKU, $ekspEnt['nomorIdentitas']);
        $this->assertSame(self::OFFICIAL_ADDRESS, $ekspEnt['alamatEntitas']);

        // Verify zero PT GENIE Logistik or genie-logistics.id remains in templates, catalog, or mail configs
        $catalogJson = json_encode(SystemParameterCatalog::all());
        $this->assertStringNotContainsStringIgnoringCase('GENIE Logistik', (string) $catalogJson);
        $this->assertStringNotContainsStringIgnoringCase('genie-logistics', (string) $catalogJson);
        $this->assertStringNotContainsString('01.234.567.8-012.000', (string) $catalogJson);

        foreach (DocumentTemplate::all() as $tpl) {
            $blob = $tpl->subject . ' ' . $tpl->body . ' ' . $tpl->footer_notes . ' ' . $tpl->terms_and_conditions;
            $this->assertStringNotContainsStringIgnoringCase('GENIE Logistik', $blob);
            $this->assertStringNotContainsStringIgnoringCase('genie-logistics', $blob);
        }

        foreach (['marketing', 'finance', 'document', 'traffic', 'hrm', 'do'] as $div) {
            $cfg = DivisionMailService::getDivisionConfig($div);
            $blob = implode(' ', [$cfg['from_address'], $cfg['from_name'], $cfg['reply_to'], $cfg['default_subject']]);
            $this->assertStringNotContainsStringIgnoringCase('GENIE Logistik', $blob);
            $this->assertStringNotContainsStringIgnoringCase('genie-logistics', $blob);
        }
    }

    public function test_migration_cleans_legacy_placeholder_ppjk_and_genie_logistic_records_in_database(): void
    {
        $this->seed();
        DocumentTemplate::seedDefaults();

        // Simulate stale production server rows before migration runs
        SystemSetting::set('company_name', 'PT GENIE Logistik Indonesia', 'company');
        SystemSetting::set('company_npwp', '012345678012000', 'company');
        SystemSetting::set('company_address', 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara', 'company');
        SystemSetting::set('company_profile', [
            'name' => 'PT GENIE Logistik Indonesia',
            'npwp' => '01.234.567.8-012.000',
            'address' => 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara',
            'email' => 'ops@genie-logistics.co.id',
            'phone' => '+62 21 5299 8000',
        ], 'company');

        DocumentTemplate::where('code', 'EMAIL_FINANCE_DEFAULT')->update([
            'subject' => 'Tagihan - PT GENIE Logistik Indonesia',
            'footer_notes' => 'PT GENIE LOGISTIK INDONESIA - Divisi Finance',
        ]);

        EmailAccount::updateOrCreate(
            ['code' => 'finance'],
            [
                'name' => 'Finance & Penagihan',
                'email_address' => 'finance@genie-logistics.id',
                'display_name' => 'GENIE Finance',
                'reply_to' => 'finance@genie-logistics.id',
                'signature_html' => '<p>PT GENIE Logistik Indonesia</p>',
                'required_permission' => 'finance.view',
                'is_active' => true,
            ]
        );

        $doc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261217000099',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'nama_perusahaan_lokal' => 'PT GENIE Logistik Indonesia',
            'npwp_perusahaan_lokal' => '012345678012000',
            'raw_payload' => [
                'entitas' => [
                    ['kodeEntitas' => '1', 'kodeJenisIdentitas' => '5', 'nomorIdentitas' => '012345678012000', 'namaEntitas' => 'PT GENIE Logistik Indonesia', 'alamatEntitas' => 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara'],
                    ['kodeEntitas' => '4', 'kodeJenisIdentitas' => '5', 'nomorIdentitas' => '012345678012000', 'namaEntitas' => 'PT GENIE Logistik Indonesia', 'alamatEntitas' => 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara'],
                ],
            ],
        ]);

        $migration = require database_path('migrations/2026_12_17_000001_sync_official_ppjk_profile_and_clean_placeholder_data.php');
        $migration->up();

        $this->assertSame(self::OFFICIAL_NAME, SystemSetting::get('company_name'));
        $this->assertSame(self::OFFICIAL_NPWP, SystemSetting::get('company_npwp'));
        $this->assertSame(self::OFFICIAL_ADDRESS, SystemSetting::get('company_address'));

        $cp = CompanyProfile::get();
        $this->assertSame(self::OFFICIAL_NAME, $cp['name']);
        $this->assertSame(self::OFFICIAL_NPWP, $cp['npwp']);
        $this->assertSame(self::OFFICIAL_ADDRESS, $cp['address']);
        $this->assertSame('admin@agungtranssolusindo.com', $cp['email']);

        $finTpl = DocumentTemplate::where('code', 'EMAIL_FINANCE_DEFAULT')->firstOrFail();
        $this->assertStringNotContainsStringIgnoringCase('GENIE Logistik', $finTpl->subject . ' ' . $finTpl->footer_notes);

        $finAcc = EmailAccount::where('code', 'finance')->firstOrFail();
        $this->assertSame('finance@agungtranssolusindo.com', $finAcc->email_address);
        $this->assertStringNotContainsStringIgnoringCase('GENIE Logistik', $finAcc->signature_html);

        $doc->refresh();
        $this->assertSame(self::OFFICIAL_NAME, $doc->nama_perusahaan_lokal);
        $this->assertSame(self::OFFICIAL_NPWP, $doc->npwp_perusahaan_lokal);
        $this->assertSame(self::OFFICIAL_NITKU, $doc->raw_payload['entitas'][1]['nomorIdentitas']);
        $this->assertSame(self::OFFICIAL_ADDRESS, $doc->raw_payload['entitas'][1]['alamatEntitas']);
    }
}
