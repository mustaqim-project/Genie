<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise Assets Management, Project Management & Google Calendar Integration
     */
    public function up(): void
    {
        // 1. Upgrade tabel assets untuk Aset Perusahaan (Bangunan, Tanah, Kendaraan, Mesin) & Aset Karyawan
        if (Schema::hasTable('assets')) {
            Schema::table('assets', function (Blueprint $table) {
                if (!Schema::hasColumn('assets', 'category')) {
                    $table->string('category', 40)->default('IT_EQUIPMENT')->after('name');
                }
                if (!Schema::hasColumn('assets', 'ownership_scope')) {
                    $table->string('ownership_scope', 30)->default('EMPLOYEE_ASSIGNABLE')->after('category');
                }
                if (!Schema::hasColumn('assets', 'serial_or_cert_no')) {
                    $table->string('serial_or_cert_no', 120)->nullable()->after('ownership_scope');
                }
                if (!Schema::hasColumn('assets', 'location')) {
                    $table->string('location', 150)->nullable()->after('serial_or_cert_no');
                }
                if (!Schema::hasColumn('assets', 'condition')) {
                    $table->string('condition', 30)->default('GOOD')->after('status');
                }
                if (!Schema::hasColumn('assets', 'purchase_date')) {
                    $table->date('purchase_date')->nullable()->after('purchase_value');
                }
                if (!Schema::hasColumn('assets', 'useful_life_years')) {
                    $table->smallInteger('useful_life_years')->default(5)->after('purchase_date');
                }
                if (!Schema::hasColumn('assets', 'salvage_value')) {
                    $table->decimal('salvage_value', 18, 2)->default(0)->after('useful_life_years');
                }
                if (!Schema::hasColumn('assets', 'maintenance_due_date')) {
                    $table->date('maintenance_due_date')->nullable()->after('salvage_value');
                }
                if (!Schema::hasColumn('assets', 'insurance_expiry_date')) {
                    $table->date('insurance_expiry_date')->nullable()->after('maintenance_due_date');
                }
                if (!Schema::hasColumn('assets', 'notes')) {
                    $table->text('notes')->nullable()->after('insurance_expiry_date');
                }
            });
        }

        // 2. Tabel Enterprise Projects
        if (!Schema::hasTable('projects')) {
            Schema::create('projects', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('code', 50)->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('category', 40)->default('OPERATIONAL'); // OPERATIONAL, INFRASTRUCTURE, IT, EXPANSION, COMPLIANCE
                $table->uuid('manager_user_id')->nullable()->index();
                $table->uuid('client_id')->nullable()->index();
                $table->string('status', 30)->default('PLANNING')->index(); // PLANNING, ACTIVE, ON_HOLD, COMPLETED, CANCELLED
                $table->string('priority', 20)->default('MEDIUM'); // LOW, MEDIUM, HIGH, CRITICAL
                $table->date('start_date')->nullable();
                $table->date('due_date')->nullable()->index();
                $table->decimal('budget_idr', 18, 2)->default(0);
                $table->tinyInteger('progress_pct')->default(0);
                $table->uuid('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 3. Hubungkan tabel todos ke projects
        if (Schema::hasTable('todos') && !Schema::hasColumn('todos', 'project_id')) {
            Schema::table('todos', function (Blueprint $table) {
                $table->uuid('project_id')->nullable()->index()->after('shipment_id');
            });
        }

        // 4. Tabel Kalender Kegiatan & Agenda
        if (!Schema::hasTable('calendar_events')) {
            Schema::create('calendar_events', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id')->index();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('event_type', 30)->default('MEETING'); // MEETING, DEADLINE, AUDIT, FIELD_VISIT, MAINTENANCE, HOLIDAY, PERSONAL
                $table->string('location', 200)->nullable();
                $table->timestamp('start_at')->index();
                $table->timestamp('end_at')->nullable();
                $table->boolean('all_day')->default(false);
                $table->uuid('project_id')->nullable()->index();
                $table->uuid('todo_id')->nullable()->index();
                $table->string('google_event_id', 255)->nullable()->index();
                $table->string('google_calendar_id', 255)->nullable();
                $table->string('sync_status', 30)->default('LOCAL_ONLY'); // LOCAL_ONLY, SYNCED, PENDING_SYNC, ERROR
                $table->timestamp('last_synced_at')->nullable();
                $table->uuid('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 5. Tabel Token OAuth Google Calendar per Pengguna
        if (!Schema::hasTable('google_calendar_tokens')) {
            Schema::create('google_calendar_tokens', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id')->unique();
                $table->string('google_email')->nullable();
                $table->text('access_token');
                $table->text('refresh_token')->nullable();
                $table->timestamp('token_expires_at')->nullable();
                $table->string('calendar_id')->default('primary');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('google_calendar_tokens');
        Schema::dropIfExists('calendar_events');

        if (Schema::hasTable('todos') && Schema::hasColumn('todos', 'project_id')) {
            Schema::table('todos', function (Blueprint $table) {
                $table->dropColumn('project_id');
            });
        }

        Schema::dropIfExists('projects');

        if (Schema::hasTable('assets')) {
            Schema::table('assets', function (Blueprint $table) {
                $cols = array_filter([
                    'category', 'ownership_scope', 'serial_or_cert_no', 'location',
                    'condition', 'purchase_date', 'useful_life_years', 'salvage_value',
                    'maintenance_due_date', 'insurance_expiry_date', 'notes',
                ], fn ($c) => Schema::hasColumn('assets', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
