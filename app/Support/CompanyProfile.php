<?php

namespace App\Support;

use App\Models\SystemSetting;

class CompanyProfile
{
    public const DEFAULT_NAME = 'PT AGUNG TRANS SOLUSINDO';
    public const DEFAULT_NPWP = '090.556.604.8-034.000';
    public const DEFAULT_ADDRESS = 'Jl. Trembesi No.Blok D, Pademangan Tim., Kec. Pademangan, Jakarta Utara, DKI Jakarta 14410, Indonesia';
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
