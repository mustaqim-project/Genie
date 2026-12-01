<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'truck_plate_number')) {
                $table->string('truck_plate_number', 50)->nullable()->after('trucking_vendor_name');
            }
            if (!Schema::hasColumn('shipments', 'driver_name')) {
                $table->string('driver_name', 120)->nullable()->after('truck_plate_number');
            }
            if (!Schema::hasColumn('shipments', 'surat_jalan_number')) {
                $table->string('surat_jalan_number', 100)->nullable()->after('driver_name');
            }
            if (!Schema::hasColumn('shipments', 'gate_out_at')) {
                $table->dateTime('gate_out_at')->nullable()->after('surat_jalan_number');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $cols = [];
            foreach (['truck_plate_number', 'driver_name', 'surat_jalan_number', 'gate_out_at'] as $col) {
                if (Schema::hasColumn('shipments', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
