<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Employees: add tax_id_npwp so PPh 21 TER / Pasal 17 does not penalize NPWP holders +20%
        if (Schema::hasTable('employees') && !Schema::hasColumn('employees', 'tax_id_npwp')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('tax_id_npwp', 30)->nullable()->after('tax_ptkp_status');
            });
        }

        // 2. Vendor Bills: add created_by_user_id (SoD), rejection tracking & SoftDeletes
        if (Schema::hasTable('vendor_bills')) {
            Schema::table('vendor_bills', function (Blueprint $table) {
                if (!Schema::hasColumn('vendor_bills', 'created_by_user_id')) {
                    $table->uuid('created_by_user_id')->nullable()->after('shipment_id')->index();
                }
                if (!Schema::hasColumn('vendor_bills', 'rejected_reason')) {
                    $table->text('rejected_reason')->nullable()->after('approved_by_id');
                }
                if (!Schema::hasColumn('vendor_bills', 'rejected_by_id')) {
                    $table->uuid('rejected_by_id')->nullable()->after('rejected_reason');
                }
                if (!Schema::hasColumn('vendor_bills', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable()->after('rejected_by_id');
                }
                if (!Schema::hasColumn('vendor_bills', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 3. Client Invoices: approval gate + Credit/Debit Note support
        if (Schema::hasTable('client_invoices')) {
            Schema::table('client_invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('client_invoices', 'approval_status')) {
                    $table->string('approval_status', 30)->default('APPROVED')->after('status');
                }
                if (!Schema::hasColumn('client_invoices', 'approved_by_id')) {
                    $table->uuid('approved_by_id')->nullable()->after('approval_status');
                }
                if (!Schema::hasColumn('client_invoices', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by_id');
                }
                if (!Schema::hasColumn('client_invoices', 'note_type')) {
                    $table->string('note_type', 20)->default('INVOICE')->after('invoice_type'); // INVOICE, CREDIT_NOTE, DEBIT_NOTE
                }
                if (!Schema::hasColumn('client_invoices', 'parent_invoice_id')) {
                    $table->uuid('parent_invoice_id')->nullable()->index();
                }
            });
        }

        // 4. Client Deposits: refund/adjustment/confirmation tracking
        if (Schema::hasTable('client_deposits')) {
            Schema::table('client_deposits', function (Blueprint $table) {
                if (!Schema::hasColumn('client_deposits', 'refunded_amount_idr')) {
                    $table->decimal('refunded_amount_idr', 18, 2)->default(0)->after('saldo_sisa');
                }
                if (!Schema::hasColumn('client_deposits', 'adjusted_amount_idr')) {
                    $table->decimal('adjusted_amount_idr', 18, 2)->default(0)->after('refunded_amount_idr');
                }
                if (!Schema::hasColumn('client_deposits', 'confirmed_by_id')) {
                    $table->uuid('confirmed_by_id')->nullable()->after('created_by_user_id');
                }
                if (!Schema::hasColumn('client_deposits', 'confirmed_at')) {
                    $table->timestamp('confirmed_at')->nullable()->after('confirmed_by_id');
                }
            });
        }

        // 5. Approvals: enterprise centralized approval metadata
        if (Schema::hasTable('approvals')) {
            Schema::table('approvals', function (Blueprint $table) {
                if (!Schema::hasColumn('approvals', 'module')) {
                    $table->string('module', 60)->nullable()->after('object_id')->index();
                }
                if (!Schema::hasColumn('approvals', 'requester_id')) {
                    $table->uuid('requester_id')->nullable()->after('module')->index();
                }
                if (!Schema::hasColumn('approvals', 'shipment_id')) {
                    $table->uuid('shipment_id')->nullable()->after('requester_id')->index();
                }
                if (!Schema::hasColumn('approvals', 'priority')) {
                    $table->string('priority', 20)->default('NORMAL')->after('approver_role');
                }
                if (!Schema::hasColumn('approvals', 'amount')) {
                    $table->decimal('amount', 18, 2)->nullable()->after('priority');
                }
                if (!Schema::hasColumn('approvals', 'decision_notes')) {
                    $table->text('decision_notes')->nullable()->after('reason');
                }
                if (!Schema::hasColumn('approvals', 'delegated_to_id')) {
                    $table->uuid('delegated_to_id')->nullable()->after('decided_by_id')->index();
                }
                if (!Schema::hasColumn('approvals', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 6. Client HS Codes: approval & effective period
        if (Schema::hasTable('client_hs_codes')) {
            Schema::table('client_hs_codes', function (Blueprint $table) {
                if (!Schema::hasColumn('client_hs_codes', 'approval_status')) {
                    $table->string('approval_status', 30)->default('APPROVED')->after('catatan_lartas');
                }
                if (!Schema::hasColumn('client_hs_codes', 'approved_by_id')) {
                    $table->uuid('approved_by_id')->nullable()->after('approval_status');
                }
                if (!Schema::hasColumn('client_hs_codes', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by_id');
                }
                if (!Schema::hasColumn('client_hs_codes', 'effective_from')) {
                    $table->date('effective_from')->nullable()->after('approved_at');
                }
                if (!Schema::hasColumn('client_hs_codes', 'effective_until')) {
                    $table->date('effective_until')->nullable()->after('effective_from');
                }
                if (!Schema::hasColumn('client_hs_codes', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 7. Shipment Cross-Document Discrepancy Center
        if (!Schema::hasTable('shipment_discrepancies')) {
            Schema::create('shipment_discrepancies', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
                $table->string('field_key', 80);
                $table->string('field_label', 120);
                $table->string('source_a_doc', 60);
                $table->text('source_a_value')->nullable();
                $table->string('source_b_doc', 60);
                $table->text('source_b_value')->nullable();
                $table->string('severity', 20)->default('WARNING'); // CRITICAL, BLOCKING, WARNING
                $table->string('status', 20)->default('OPEN'); // OPEN, RESOLVED, IGNORED
                $table->uuid('pic_user_id')->nullable()->index();
                $table->uuid('resolved_by_id')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->text('resolution_note')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['shipment_id', 'status']);
            });
        }

        // 8. MCP Idempotency Keys
        if (!Schema::hasTable('mcp_idempotency_keys')) {
            Schema::create('mcp_idempotency_keys', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('idempotency_key', 128)->unique();
                $table->string('tool_name', 100);
                $table->uuid('actor_user_id')->nullable()->index();
                $table->longText('response_json');
                $table->timestamp('created_at')->useCurrent();
            });
        }

        // 9. Tax Rules Table (No hardcoded tax rules)
        if (!Schema::hasTable('tax_rules')) {
            Schema::create('tax_rules', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('tax_type', 40)->index(); // PPN_JASA, PPH_23, PPH_21_NON_NPWP, PPH_FINAL
                $table->decimal('rate_pct', 8, 4);
                $table->string('tax_base_description', 200);
                $table->date('effective_from');
                $table->date('effective_until')->nullable();
                $table->string('regulatory_reference', 150);
                $table->string('calculation_method', 60)->default('PERCENTAGE_OF_BASE');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 9b. shipments.doc_review_sent_by_id for Document Review SoD enforcement
        if (Schema::hasTable('shipments') && !Schema::hasColumn('shipments', 'doc_review_sent_by_id')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->uuid('doc_review_sent_by_id')->nullable()->after('doc_review_sent_at');
            });
        }

        // 10. SoftDeletes across operational/master entities for Recycle Bin & Restore
        $softDeleteTables = [
            'expense_requests',
            'do_payment_requests',
            'assets',
            'work_locations',
            'shifts',
            'document_templates',
            'email_accounts',
            'employment_contracts',
            'leave_requests',
            'overtime_requests',
            'cash_advances',
            'attendance_corrections',
            'projects',
        ];
        foreach ($softDeleteTables as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'deleted_at')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rules');
        Schema::dropIfExists('mcp_idempotency_keys');
        Schema::dropIfExists('shipment_discrepancies');
    }
};
