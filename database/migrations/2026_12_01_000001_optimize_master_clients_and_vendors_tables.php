<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipping_vendors')) {
            Schema::table('shipping_vendors', function (Blueprint $table) {
                if (!Schema::hasColumn('shipping_vendors', 'vendor_type')) {
                    $table->string('vendor_type', 30)->default('SHIPPING_LINE')->after('code')->index();
                }
                if (!Schema::hasColumn('shipping_vendors', 'npwp')) {
                    $table->string('npwp', 40)->nullable()->after('address');
                }
                if (!Schema::hasColumn('shipping_vendors', 'fleet_types')) {
                    $table->string('fleet_types', 255)->nullable()->after('npwp');
                }
                if (!Schema::hasColumn('shipping_vendors', 'service_area')) {
                    $table->string('service_area', 255)->nullable()->after('fleet_types');
                }
                if (!Schema::hasColumn('shipping_vendors', 'notes')) {
                    $table->text('notes')->nullable()->after('bank_account_name');
                }
            });
        }

        if (Schema::hasTable('clients')) {
            Schema::table('clients', function (Blueprint $table) {
                if (!Schema::hasColumn('clients', 'client_type')) {
                    $table->string('client_type', 40)->default('IMPORTIR_UMUM')->nullable()->after('nib')->index();
                }
                if (!Schema::hasColumn('clients', 'city')) {
                    $table->string('city', 100)->nullable()->after('address');
                }
                if (!Schema::hasColumn('clients', 'credit_limit_idr')) {
                    $table->decimal('credit_limit_idr', 18, 2)->default(0)->after('surat_kuasa_expired_at');
                }
                if (!Schema::hasColumn('clients', 'payment_terms_days')) {
                    $table->unsignedInteger('payment_terms_days')->default(14)->after('credit_limit_idr');
                }
                if (!Schema::hasColumn('clients', 'notes')) {
                    $table->text('notes')->nullable()->after('payment_terms_days');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shipping_vendors')) {
            if (Schema::hasColumn('shipping_vendors', 'vendor_type')) {
                try {
                    Schema::table('shipping_vendors', fn (Blueprint $table) => $table->dropIndex(['vendor_type']));
                } catch (\Throwable) {
                }
            }
            foreach (['vendor_type', 'npwp', 'fleet_types', 'service_area', 'notes'] as $col) {
                if (Schema::hasColumn('shipping_vendors', $col)) {
                    Schema::table('shipping_vendors', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }

        if (Schema::hasTable('clients')) {
            if (Schema::hasColumn('clients', 'client_type')) {
                try {
                    Schema::table('clients', fn (Blueprint $table) => $table->dropIndex(['client_type']));
                } catch (\Throwable) {
                }
            }
            foreach (['client_type', 'city', 'credit_limit_idr', 'payment_terms_days', 'notes'] as $col) {
                if (Schema::hasColumn('clients', $col)) {
                    Schema::table('clients', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
    }
};
