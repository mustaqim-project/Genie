<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Perluas crm_contacts dengan kolom PIC komersial & SoftDeletes
        if (Schema::hasTable('crm_contacts')) {
            Schema::table('crm_contacts', function (Blueprint $table) {
                if (!Schema::hasColumn('crm_contacts', 'email')) {
                    $table->string('email', 150)->nullable()->after('phone');
                }
                if (!Schema::hasColumn('crm_contacts', 'position')) {
                    $table->string('position', 100)->nullable()->after('email');
                }
                if (!Schema::hasColumn('crm_contacts', 'is_primary')) {
                    $table->boolean('is_primary')->default(false)->after('opt_in');
                }
                if (!Schema::hasColumn('crm_contacts', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('is_primary');
                }
                if (!Schema::hasColumn('crm_contacts', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 2. Master Gudang & Alamat Bongkar/Muat Klien (client_warehouses)
        if (!Schema::hasTable('client_warehouses')) {
            Schema::create('client_warehouses', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
                $table->string('code', 40)->nullable();
                $table->string('name');
                $table->text('address');
                $table->string('city', 100)->nullable();
                $table->string('province', 100)->nullable();
                $table->string('postal_code', 20)->nullable();
                $table->string('pic_name', 120)->nullable();
                $table->string('pic_phone', 40)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->integer('geofence_radius_m')->default(150);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 3. Master Tarif Vendor Pelayaran & Trucking (vendor_rates)
        if (!Schema::hasTable('vendor_rates')) {
            Schema::create('vendor_rates', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('shipping_vendor_id')->constrained('shipping_vendors')->cascadeOnDelete();
                $table->string('rate_code', 40)->nullable();
                $table->string('service_type', 60)->default('TRUCKING');
                $table->string('route_origin', 120)->nullable();
                $table->string('route_destination', 120)->nullable();
                $table->string('container_size', 30)->nullable();
                $table->string('unit', 30)->default('CONTAINER');
                $table->string('currency', 10)->default('IDR');
                $table->decimal('rate_amount', 18, 2)->default(0);
                $table->date('valid_from')->nullable();
                $table->date('valid_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_rates');
        Schema::dropIfExists('client_warehouses');

        if (Schema::hasTable('crm_contacts')) {
            Schema::table('crm_contacts', function (Blueprint $table) {
                foreach (['email', 'position', 'is_primary', 'is_active', 'deleted_at'] as $col) {
                    if (Schema::hasColumn('crm_contacts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
