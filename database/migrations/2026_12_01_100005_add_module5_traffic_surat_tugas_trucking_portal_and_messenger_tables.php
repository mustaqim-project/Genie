<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipments') && !Schema::hasColumn('shipments', 'driver_phone')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->string('driver_phone', 40)->nullable()->after('driver_name');
            });
        }

        if (!Schema::hasTable('surat_tugas_pengeluarans')) {
            Schema::create('surat_tugas_pengeluarans', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('shipment_id')->index();
                $table->string('surat_no', 60)->unique();
                $table->string('container_no', 120)->nullable();
                $table->string('bl_number', 120)->nullable();
                $table->string('aju_number', 120)->nullable();
                $table->string('client_name', 160)->nullable();
                $table->string('transport_mode', 20)->default('SEA');
                $table->string('vessel_flight_name', 160)->nullable();
                $table->string('cargo_type', 20)->default('FCL');
                $table->decimal('tonnage_kg', 12, 2)->nullable();
                $table->decimal('volume_cbm', 12, 2)->nullable();
                $table->string('warehouse_name', 160)->nullable();
                $table->text('notes')->nullable();
                $table->uuid('created_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('trucking_portal_tokens')) {
            Schema::create('trucking_portal_tokens', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('shipment_id')->index();
                $table->uuid('vendor_id')->nullable();
                $table->string('vendor_name', 160)->nullable();
                $table->string('token', 80)->unique();
                $table->timestamp('expires_at')->nullable();
                $table->string('driver_name', 120)->nullable();
                $table->string('driver_phone', 40)->nullable();
                $table->string('truck_plate_number', 40)->nullable();
                $table->string('surat_jalan_path', 255)->nullable();
                $table->string('invoice_path', 255)->nullable();
                $table->string('lolo_path', 255)->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('messenger_tasks')) {
            Schema::create('messenger_tasks', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('task_no', 60)->unique();
                $table->uuid('shipment_id')->nullable()->index();
                $table->uuid('messenger_user_id')->nullable();
                $table->string('messenger_name', 120);
                $table->string('task_type', 20)->default('KIRIM');
                $table->string('destination', 255);
                $table->string('document_item', 255);
                $table->string('status', 30)->default('ASSIGNED')->index();
                $table->string('photo_path', 255)->nullable();
                $table->decimal('gps_latitude', 10, 7)->nullable();
                $table->decimal('gps_longitude', 10, 7)->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_tasks');
        Schema::dropIfExists('trucking_portal_tokens');
        Schema::dropIfExists('surat_tugas_pengeluarans');

        if (Schema::hasTable('shipments') && Schema::hasColumn('shipments', 'driver_phone')) {
            Schema::table('shipments', fn (Blueprint $table) => $table->dropColumn('driver_phone'));
        }
    }
};
