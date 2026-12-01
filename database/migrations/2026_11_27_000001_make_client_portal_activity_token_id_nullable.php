<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('client_portal_activity') && Schema::hasColumn('client_portal_activity', 'token_id')) {
            Schema::table('client_portal_activity', function (Blueprint $table) {
                $table->uuid('token_id')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('client_portal_activity') && Schema::hasColumn('client_portal_activity', 'token_id')) {
            $hasNullTokenId = DB::table('client_portal_activity')->whereNull('token_id')->exists();
            if (!$hasNullTokenId) {
                Schema::table('client_portal_activity', function (Blueprint $table) {
                    $table->uuid('token_id')->nullable(false)->change();
                });
            }
        }
    }
};
