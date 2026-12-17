<?php

namespace App\Support;

use App\Models\SystemSetting;

class CompanyProfile
{
    public const DEFAULT_NAME = 'PT Agung Trans Solusindo';
    public const DEFAULT_NPWP = '0905566048034000';
    public const DEFAULT_ADDRESS = 'THE MANSION TOWER FONTANA LT.30 UNIT BF-30BI JL TREMBESI BANDAR BARU KOMPLEK KEMAYORAN D4 RT. 000 RW. 000, PADEMANGAN TIMUR, PADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA';
    public const DEFAULT_PHONE = '02138882136';
    public const DEFAULT_EMAIL = 'admin@agungtranssolusindo.com';
    public const DEFAULT_BANK_BCA = 'BCA, Agung Trans Solusindo 288-8805-333';
    public const DEFAULT_BANK_MANDIRI = 'MANDIRI, Agung Trans Solusindo 118-00156-94481';
    public const DEFAULT_BANK_INFO = 'BCA a/n Agung Trans Solusindo: 288-8805-333 | Mandiri a/n Agung Trans Solusindo: 118-00156-94481';

    /**
     * Single source of truth for PT Agung Trans Solusindo company & banking details.
     *
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $profileSetting = SystemSetting::get('company_profile', []);
        if (!is_array($profileSetting)) {
            $profileSetting = [];
        }

        $name = (string) ($profileSetting['name'] ?? SystemSetting::get('company_name', self::DEFAULT_NAME) ?: self::DEFAULT_NAME);
        $npwp = (string) ($profileSetting['npwp'] ?? SystemSetting::get('company_npwp', self::DEFAULT_NPWP) ?: self::DEFAULT_NPWP);
        $address = (string) ($profileSetting['address'] ?? SystemSetting::get('company_address', self::DEFAULT_ADDRESS) ?: self::DEFAULT_ADDRESS);
        $phone = (string) ($profileSetting['phone'] ?? self::DEFAULT_PHONE);
        $email = (string) ($profileSetting['email'] ?? self::DEFAULT_EMAIL);
        $nib = (string) (SystemSetting::get('company_nib', '') ?: '');
        $bankInfo = (string) (SystemSetting::get('email_finance_bank_info', self::DEFAULT_BANK_INFO) ?: self::DEFAULT_BANK_INFO);

        return [
            'name' => $name,
            'npwp' => $npwp,
            'nib' => $nib,
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'bank_bca' => self::DEFAULT_BANK_BCA,
            'bank_mandiri' => self::DEFAULT_BANK_MANDIRI,
            'bank_info_text' => $bankInfo,
        ];
    }
}
