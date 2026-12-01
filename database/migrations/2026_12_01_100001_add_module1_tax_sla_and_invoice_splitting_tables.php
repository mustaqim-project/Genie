<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('shipment_stage_slas')) {
            Schema::create('shipment_stage_slas', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('process_key', 40);
                $table->string('service_type', 30)->default('IMPORT');
                $table->string('title', 120);
                $table->unsignedInteger('target_hours')->default(8);
                $table->unsignedInteger('warning_pct')->default(80);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['process_key', 'service_type']);
            });
        }

        if (Schema::hasTable('client_invoices')) {
            Schema::table('client_invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('client_invoices', 'invoice_type')) {
                    $table->string('invoice_type', 30)->default('JASA')->after('invoice_no')->index();
                }
                if (!Schema::hasColumn('client_invoices', 'hpp_idr')) {
                    $table->decimal('hpp_idr', 18, 2)->default(0)->after('subtotal_idr');
                }
                if (!Schema::hasColumn('client_invoices', 'ppn_rate_pct')) {
                    $table->decimal('ppn_rate_pct', 6, 3)->default(1.1)->after('ppn_jasa_idr');
                }
                if (!Schema::hasColumn('client_invoices', 'pph_type')) {
                    $table->string('pph_type', 50)->nullable()->after('ppn_rate_pct');
                }
                if (!Schema::hasColumn('client_invoices', 'pph_rate_pct')) {
                    $table->decimal('pph_rate_pct', 6, 3)->default(0)->after('pph_type');
                }
                if (!Schema::hasColumn('client_invoices', 'pph_amount_idr')) {
                    $table->decimal('pph_amount_idr', 18, 2)->default(0)->after('pph_rate_pct');
                }
                if (!Schema::hasColumn('client_invoices', 'paid_amount_idr')) {
                    $table->decimal('paid_amount_idr', 18, 2)->default(0)->after('sisa_tagihan_idr');
                }
                if (!Schema::hasColumn('client_invoices', 'revision_number')) {
                    $table->unsignedInteger('revision_number')->default(0)->after('status');
                }
                if (!Schema::hasColumn('client_invoices', 'parent_invoice_id')) {
                    $table->uuid('parent_invoice_id')->nullable()->after('revision_number');
                }
                if (!Schema::hasColumn('client_invoices', 'revision_reason')) {
                    $table->string('revision_reason', 500)->nullable()->after('parent_invoice_id');
                }
                if (!Schema::hasColumn('client_invoices', 'proof_file_path')) {
                    $table->string('proof_file_path', 255)->nullable()->after('catatan_pembayaran');
                }
            });
        }

        if (Schema::hasTable('client_invoice_lines')) {
            Schema::table('client_invoice_lines', function (Blueprint $table) {
                if (!Schema::hasColumn('client_invoice_lines', 'line_kind')) {
                    $table->string('line_kind', 20)->default('JASA')->after('description');
                }
                if (!Schema::hasColumn('client_invoice_lines', 'qty')) {
                    $table->decimal('qty', 12, 2)->default(1)->after('line_kind');
                }
                if (!Schema::hasColumn('client_invoice_lines', 'unit_price_idr')) {
                    $table->decimal('unit_price_idr', 18, 2)->default(0)->after('qty');
                }
                if (!Schema::hasColumn('client_invoice_lines', 'hpp_idr')) {
                    $table->decimal('hpp_idr', 18, 2)->default(0)->after('unit_price_idr');
                }
                if (!Schema::hasColumn('client_invoice_lines', 'proof_file_path')) {
                    $table->string('proof_file_path', 255)->nullable()->after('cost_item_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('client_invoice_lines')) {
            foreach (['line_kind', 'qty', 'unit_price_idr', 'hpp_idr', 'proof_file_path'] as $col) {
                if (Schema::hasColumn('client_invoice_lines', $col)) {
                    Schema::table('client_invoice_lines', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }

        if (Schema::hasTable('client_invoices')) {
            if (Schema::hasColumn('client_invoices', 'invoice_type')) {
                try {
                    Schema::table('client_invoices', fn (Blueprint $table) => $table->dropIndex(['invoice_type']));
                } catch (\Throwable) {
                }
            }
            foreach ([
                'invoice_type', 'hpp_idr', 'ppn_rate_pct', 'pph_type', 'pph_rate_pct',
                'pph_amount_idr', 'paid_amount_idr', 'revision_number', 'parent_invoice_id',
                'revision_reason', 'proof_file_path',
            ] as $col) {
                if (Schema::hasColumn('client_invoices', $col)) {
                    Schema::table('client_invoices', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }

        Schema::dropIfExists('shipment_stage_slas');
    }
};
