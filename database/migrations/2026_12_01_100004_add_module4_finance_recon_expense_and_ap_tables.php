<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('expense_requests')) {
            Schema::create('expense_requests', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('request_no', 60)->unique();
                $table->uuid('shipment_id')->nullable()->index();
                $table->string('requester_division', 40)->default('TRAFFIC')->index();
                $table->string('category', 80);
                $table->string('description', 255);
                $table->decimal('amount_idr', 18, 2)->default(0);
                $table->string('payee_name', 160)->nullable();
                $table->string('payee_account', 255)->nullable();
                $table->string('attachment_path', 255)->nullable();
                $table->string('payment_proof_path', 255)->nullable();
                $table->string('status', 30)->default('PENDING')->index();
                $table->uuid('requested_by_user_id')->nullable();
                $table->uuid('approved_by_user_id')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('rejection_reason', 500)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bank_reconciliation_batches')) {
            Schema::create('bank_reconciliation_batches', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('account_id')->nullable()->index();
                $table->string('bank_code', 20)->default('BCA');
                $table->date('date_from');
                $table->date('date_to');
                $table->string('filename', 255);
                $table->unsignedInteger('total_lines')->default(0);
                $table->unsignedInteger('matched_count')->default(0);
                $table->unsignedInteger('unmatched_count')->default(0);
                $table->decimal('total_credit_idr', 18, 2)->default(0);
                $table->decimal('total_debit_idr', 18, 2)->default(0);
                $table->uuid('uploaded_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bank_statement_lines')) {
            Schema::create('bank_statement_lines', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('batch_id')->index();
                $table->string('bank_code', 20);
                $table->date('trx_date')->index();
                $table->string('description', 500);
                $table->string('reference_no', 120)->nullable();
                $table->string('direction', 10)->default('CR');
                $table->decimal('amount_idr', 18, 2)->default(0);
                $table->decimal('balance_idr', 18, 2)->nullable();
                $table->string('match_status', 30)->default('UNMATCHED')->index();
                $table->uuid('matched_trx_id')->nullable()->index();
                $table->string('matched_ref_label', 255)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('vendor_bills')) {
            Schema::table('vendor_bills', function (Blueprint $table) {
                if (!Schema::hasColumn('vendor_bills', 'invoice_file_path')) {
                    $table->string('invoice_file_path', 255)->nullable()->after('ref_no');
                }
                if (!Schema::hasColumn('vendor_bills', 'paid_amount_idr')) {
                    $table->decimal('paid_amount_idr', 18, 2)->default(0)->after('amount');
                }
            });
        }

        if (Schema::hasTable('vendor_payments')) {
            Schema::table('vendor_payments', function (Blueprint $table) {
                if (!Schema::hasColumn('vendor_payments', 'proof_file_path')) {
                    $table->string('proof_file_path', 255)->nullable()->after('paid_at');
                }
                if (!Schema::hasColumn('vendor_payments', 'payment_ref')) {
                    $table->string('payment_ref', 120)->nullable()->after('proof_file_path');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vendor_payments')) {
            foreach (['proof_file_path', 'payment_ref'] as $col) {
                if (Schema::hasColumn('vendor_payments', $col)) {
                    Schema::table('vendor_payments', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
        if (Schema::hasTable('vendor_bills')) {
            foreach (['invoice_file_path', 'paid_amount_idr'] as $col) {
                if (Schema::hasColumn('vendor_bills', $col)) {
                    Schema::table('vendor_bills', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }

        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_reconciliation_batches');
        Schema::dropIfExists('expense_requests');
    }
};
