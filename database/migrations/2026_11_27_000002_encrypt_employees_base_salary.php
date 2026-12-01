<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enkripsi kolom employees.base_salary secara non-destruktif & idempoten.
     */
    public function up(): void
    {
        if (!Schema::hasTable('employees') || !Schema::hasColumn('employees', 'base_salary')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->text('base_salary')->nullable()->change();
        });

        DB::table('employees')
            ->whereNotNull('base_salary')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $raw = (string) $row->base_salary;
                    if ($raw === '') {
                        continue;
                    }

                    try {
                        Crypt::decryptString($raw);
                        continue;
                    } catch (DecryptException $e) {
                        // Nilai masih plaintext -> enkripsi sekarang
                    }

                    DB::table('employees')
                        ->where('id', $row->id)
                        ->update(['base_salary' => Crypt::encryptString($raw)]);
                }
            }, 'id');
    }

    /**
     * Kembalikan kolom employees.base_salary ke decimal(18,2) dengan dekripsi aman.
     */
    public function down(): void
    {
        if (!Schema::hasTable('employees') || !Schema::hasColumn('employees', 'base_salary')) {
            return;
        }

        DB::table('employees')
            ->whereNotNull('base_salary')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $raw = (string) $row->base_salary;
                    if ($raw === '') {
                        continue;
                    }

                    try {
                        $decrypted = Crypt::decryptString($raw);
                        DB::table('employees')
                            ->where('id', $row->id)
                            ->update(['base_salary' => is_numeric($decrypted) ? $decrypted : null]);
                    } catch (DecryptException $e) {
                        // Biarkan apa adanya jika sudah numerik
                    }
                }
            }, 'id');

        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('base_salary', 18, 2)->nullable()->change();
        });
    }
};
