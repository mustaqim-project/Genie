<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'otp_verified_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('otp_verified_at')->nullable()->after('email_verified_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'otp_verified_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('otp_verified_at');
            });
        }
    }
};
