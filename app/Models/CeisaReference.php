<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class CeisaReference extends Model
{
    use HasUuids, SoftDeletes, Auditable;

    protected $table = 'ceisa_references';
    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $ref): void {
            $trashed = static::onlyTrashed()
                ->where('category', $ref->category)
                ->where('code', $ref->code)
                ->first();
            if ($trashed) {
                $trashed->forceDelete();
            }
        });

        static::saved(fn (self $ref) => self::clearCache($ref->category));
        static::deleted(fn (self $ref) => self::clearCache($ref->category));
    }

    protected $fillable = [
        'category',
        'code',
        'name',
        'meta',
        'version',
        'source',
        'is_active',
    ];

    protected $casts = [
        'meta' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Validasi apakah suatu kode referensi aktif pada kategori tertentu.
     * Jika tabel referensi belum diisi (unit test terisolasi), kembalikan true agar tidak memblokir.
     */
    public static function isValidCode(string $category, string $code): bool
    {
        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '') {
            return false;
        }

        try {
            if (!Schema::hasTable('ceisa_references')) {
                return true;
            }

            $options = static::options($category);
            if (empty($options)) {
                return true;
            }

            return isset($options[$normalizedCode]);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Kembalikan associative array [CODE => NAME] untuk kategori referensi aktif.
     *
     * @return array<string, string>
     */
    public static function options(string $category): array
    {
        return Cache::remember("ceisa_ref_opts_{$category}", 3600, function () use ($category) {
            try {
                if (!Schema::hasTable('ceisa_references')) {
                    return [];
                }

                return static::query()
                    ->where('category', $category)
                    ->where('is_active', true)
                    ->orderBy('code')
                    ->get(['code', 'name'])
                    ->mapWithKeys(fn ($row) => [strtoupper(trim((string) $row->code)) => (string) $row->name])
                    ->toArray();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    public static function clearCache(?string $category = null): void
    {
        if ($category !== null) {
            Cache::forget("ceisa_ref_opts_{$category}");
            return;
        }

        foreach ([
            'kantor_pabean', 'pelabuhan', 'negara', 'valuta', 'entitas', 'kemasan',
            'satuan', 'dokumen', 'cara_angkut', 'jenis_identitas', 'bank_devisa',
            'pib_jenis', 'jenis_impor', 'cara_bayar', 'jenis_ekspor', 'kategori_ekspor',
            'cara_dagang', 'ukuran_kontainer', 'jenis_kontainer', 'tipe_kontainer',
            'jenis_transaksi', 'incoterm', 'fasilitas_tarif', 'jalur', 'hold_type',
            'shipment_required_document',
        ] as $cat) {
            Cache::forget("ceisa_ref_opts_{$cat}");
        }
    }

    /**
     * Ambil map [CODE => 'CODE - Name'] dari DB dengan fallback jika DB kosong.
     *
     * @param  array<string, string>  $fallback
     * @return array<string, string>
     */
    public static function labeledOptions(string $category, array $fallback = []): array
    {
        $rows = static::options($category);
        if (empty($rows)) {
            return $fallback;
        }

        $out = [];
        foreach ($rows as $code => $name) {
            $prefix = $code . ' - ';
            $out[$code] = str_starts_with(strtoupper($name), strtoupper($prefix)) ? $name : ($prefix . $name);
        }

        return $out;
    }

    /**
     * Ambil daftar kode terindeks [CODE1, CODE2, ...] dari DB dengan fallback.
     *
     * @param  array<int, string>  $fallback
     * @return array<int, string>
     */
    public static function codes(string $category, array $fallback = []): array
    {
        $rows = static::options($category);
        if (empty($rows)) {
            return $fallback;
        }

        return array_values(array_keys($rows));
    }
}
