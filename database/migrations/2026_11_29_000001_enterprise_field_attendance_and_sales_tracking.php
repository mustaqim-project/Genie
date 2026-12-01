<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise Field Attendance & Salesman Tracking (F18+)
     */
    public function up(): void
    {
        // 1. Work Mode untuk Karyawan (OFFICE, FIELD, HYBRID)
        if (Schema::hasTable('employees')) {
            Schema::table('employees', function (Blueprint $table) {
                if (!Schema::hasColumn('employees', 'work_mode')) {
                    $table->string('work_mode', 20)->default('OFFICE')->after('team');
                }
            });
        }

        // 2. Metadata Absensi Lapangan (attendance_mode, accuracy_m, is_mock_location)
        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('attendance_logs', 'attendance_mode')) {
                    $table->string('attendance_mode', 20)->default('OFFICE')->after('is_geofenced');
                }
                if (!Schema::hasColumn('attendance_logs', 'accuracy_m')) {
                    $table->integer('accuracy_m')->nullable()->after('attendance_mode');
                }
                if (!Schema::hasColumn('attendance_logs', 'is_mock_location')) {
                    $table->boolean('is_mock_location')->default(false)->after('accuracy_m');
                }
            });
        }

        // 3. Koordinat GPS pada Master Client untuk Geofencing Kunjungan Sales
        if (Schema::hasTable('clients')) {
            Schema::table('clients', function (Blueprint $table) {
                if (!Schema::hasColumn('clients', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('address');
                }
                if (!Schema::hasColumn('clients', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
            });
        }

        // 4. Tambahan koordinat check-out, durasi, & nilai deal pada sales_visits
        if (Schema::hasTable('sales_visits')) {
            Schema::table('sales_visits', function (Blueprint $table) {
                if (!Schema::hasColumn('sales_visits', 'check_out_latitude')) {
                    $table->decimal('check_out_latitude', 10, 7)->nullable()->after('check_out_time');
                }
                if (!Schema::hasColumn('sales_visits', 'check_out_longitude')) {
                    $table->decimal('check_out_longitude', 10, 7)->nullable()->after('check_out_latitude');
                }
                if (!Schema::hasColumn('sales_visits', 'duration_minutes')) {
                    $table->integer('duration_minutes')->nullable()->after('check_out_longitude');
                }
                if (!Schema::hasColumn('sales_visits', 'deal_value_idr')) {
                    $table->decimal('deal_value_idr', 18, 2)->nullable()->after('result_status');
                }
            });
        }

        // 5. Tabel Ping Lokasi Real-Time & Jejak Rute Harian Salesman
        if (!Schema::hasTable('salesman_location_pings')) {
            Schema::create('salesman_location_pings', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('sales_user_id')->index();
                $table->uuid('employee_id')->nullable()->index();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->integer('accuracy_m')->nullable();
                $table->decimal('speed_kmh', 6, 2)->nullable();
                $table->smallInteger('heading')->nullable();
                $table->tinyInteger('battery_level')->nullable();
                $table->boolean('is_mock_location')->default(false);
                $table->string('activity_type', 30)->default('MOVING'); // IDLE, MOVING, AT_CLIENT, CLOCK_IN, CLOCK_OUT
                $table->uuid('current_client_id')->nullable();
                $table->timestamp('recorded_at')->index();
                $table->timestamps();

                $table->index(['sales_user_id', 'recorded_at']);
            });
        }

        // 6. Tabel Target & Pencapaian Per Salesman Per Bulan
        if (!Schema::hasTable('sales_targets')) {
            Schema::create('sales_targets', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('sales_user_id')->index();
                $table->smallInteger('period_year');
                $table->tinyInteger('period_month');
                $table->decimal('target_revenue_idr', 18, 2)->default(0);
                $table->integer('target_visits')->default(0);
                $table->integer('target_new_clients')->default(0);
                $table->integer('target_deals')->default(0);
                $table->text('notes')->nullable();
                $table->uuid('created_by')->nullable();
                $table->timestamps();

                $table->unique(['sales_user_id', 'period_year', 'period_month'], 'sales_targets_user_period_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('salesman_location_pings');

        if (Schema::hasTable('sales_visits')) {
            Schema::table('sales_visits', function (Blueprint $table) {
                $cols = array_filter(['check_out_latitude', 'check_out_longitude', 'duration_minutes', 'deal_value_idr'], fn ($c) => Schema::hasColumn('sales_visits', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('clients')) {
            Schema::table('clients', function (Blueprint $table) {
                $cols = array_filter(['latitude', 'longitude'], fn ($c) => Schema::hasColumn('clients', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                $cols = array_filter(['attendance_mode', 'accuracy_m', 'is_mock_location'], fn ($c) => Schema::hasColumn('attendance_logs', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('employees')) {
            Schema::table('employees', function (Blueprint $table) {
                if (Schema::hasColumn('employees', 'work_mode')) {
                    $table->dropColumn('work_mode');
                }
            });
        }
    }
};
