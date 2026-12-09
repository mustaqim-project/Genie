<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('shipment_step_logs')) {
            Schema::create('shipment_step_logs', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
                $table->string('track', 20)->index(); // DRAFTER | DO
                $table->unsignedSmallInteger('step_number');
                $table->string('step_code', 60)->index();
                $table->string('step_title', 140);
                $table->string('status', 25)->default('PENDING')->index(); // PENDING, IN_PROGRESS, WAITING_EXTERNAL, COMPLETED, SKIPPED
                $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedInteger('target_sla_minutes')->default(240);
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->string('sla_status', 20)->nullable()->index(); // ON_TIME, WARNING, LATE
                $table->unsignedSmallInteger('revision_count')->default(0);
                $table->text('notes')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->unique(['shipment_id', 'track', 'step_code'], 'uniq_shipment_track_step');
            });
        }

        if (!Schema::hasTable('client_shipping_accounts')) {
            Schema::create('client_shipping_accounts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
                $table->foreignUuid('shipping_vendor_id')->nullable()->constrained('shipping_vendors')->nullOnDelete();
                $table->string('shipping_line_name', 120);
                $table->string('account_code', 80)->nullable();
                $table->string('account_email', 150)->nullable();
                $table->string('account_status', 30)->default('ACTIVE')->index(); // ACTIVE, PENDING_REG, INACTIVE
                $table->timestamp('verified_at')->nullable();
                $table->foreignUuid('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('do_extensions')) {
            Schema::create('do_extensions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
                $table->unsignedSmallInteger('extension_no')->default(1);
                $table->dateTime('previous_expired_at')->nullable();
                $table->dateTime('requested_expired_at');
                $table->dateTime('approved_expired_at')->nullable();
                $table->text('reason')->nullable();
                $table->string('status', 35)->default('REQUESTED')->index(); // REQUESTED, INVOICE_UPLOADED, PAYMENT_PENDING, PAID, EXTENDED
                $table->string('invoice_file_path', 255)->nullable();
                $table->string('valid_do_file_path', 255)->nullable();
                $table->foreignUuid('do_payment_request_id')->nullable()->constrained('do_payment_requests')->nullOnDelete();
                $table->foreignUuid('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('extended_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                $cols = [
                    ['ceisa_submitted_stage', fn (Blueprint $t) => $t->string('ceisa_submitted_stage', 30)->nullable()],
                    ['ceisa_verified_at', fn (Blueprint $t) => $t->timestamp('ceisa_verified_at')->nullable()],
                    ['ceisa_verified_by_id', fn (Blueprint $t) => $t->uuid('ceisa_verified_by_id')->nullable()],
                    ['billing_payment_by', fn (Blueprint $t) => $t->string('billing_payment_by', 30)->nullable()],
                    ['billing_bpn_number', fn (Blueprint $t) => $t->string('billing_bpn_number', 80)->nullable()],
                    ['billing_paid_at', fn (Blueprint $t) => $t->timestamp('billing_paid_at')->nullable()],
                    ['billing_bpn_file_path', fn (Blueprint $t) => $t->string('billing_bpn_file_path', 255)->nullable()],
                    ['billing_email_sent_at', fn (Blueprint $t) => $t->timestamp('billing_email_sent_at')->nullable()],
                    ['do_shipping_account_checked_at', fn (Blueprint $t) => $t->timestamp('do_shipping_account_checked_at')->nullable()],
                    ['do_shipping_account_checked_by_id', fn (Blueprint $t) => $t->uuid('do_shipping_account_checked_by_id')->nullable()],
                    ['do_shipping_account_status', fn (Blueprint $t) => $t->string('do_shipping_account_status', 30)->nullable()],
                    ['do_paid_by_customer_remark', fn (Blueprint $t) => $t->boolean('do_paid_by_customer_remark')->default(false)],
                ];
                foreach ($cols as [$name, $def]) {
                    if (!Schema::hasColumn('shipments', $name)) {
                        $def($table);
                    }
                }
            });
        }

        if (Schema::hasTable('do_documents')) {
            Schema::table('do_documents', function (Blueprint $table) {
                if (!Schema::hasColumn('do_documents', 'doc_category')) {
                    $table->string('doc_category', 40)->nullable()->after('title');
                }
                if (!Schema::hasColumn('do_documents', 'do_extension_id')) {
                    $table->uuid('do_extension_id')->nullable()->after('doc_category');
                }
            });
        }

        if (Schema::hasTable('do_payment_requests')) {
            Schema::table('do_payment_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('do_payment_requests', 'paid_by_remark')) {
                    $table->string('paid_by_remark', 255)->nullable()->after('notes');
                }
                if (!Schema::hasColumn('do_payment_requests', 'is_extension')) {
                    $table->boolean('is_extension')->default(false)->after('paid_by_remark');
                }
                if (!Schema::hasColumn('do_payment_requests', 'do_extension_id')) {
                    $table->uuid('do_extension_id')->nullable()->after('is_extension');
                }
                if (!Schema::hasColumn('do_payment_requests', 'email_sent_at')) {
                    $table->timestamp('email_sent_at')->nullable()->after('paid_at');
                }
            });
        }

        if (Schema::hasTable('clients')) {
            Schema::table('clients', function (Blueprint $table) {
                if (!Schema::hasColumn('clients', 'kyc_status')) {
                    $table->string('kyc_status', 30)->default('PENDING')->after('is_active');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clients') && Schema::hasColumn('clients', 'kyc_status')) {
            Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('kyc_status'));
        }

        if (Schema::hasTable('do_payment_requests')) {
            Schema::table('do_payment_requests', function (Blueprint $table) {
                foreach (['paid_by_remark', 'is_extension', 'do_extension_id', 'email_sent_at'] as $col) {
                    if (Schema::hasColumn('do_payment_requests', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('do_documents')) {
            Schema::table('do_documents', function (Blueprint $table) {
                foreach (['doc_category', 'do_extension_id'] as $col) {
                    if (Schema::hasColumn('do_documents', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                foreach ([
                    'ceisa_submitted_stage', 'ceisa_verified_at', 'ceisa_verified_by_id',
                    'billing_payment_by', 'billing_bpn_number', 'billing_paid_at',
                    'billing_bpn_file_path', 'billing_email_sent_at',
                    'do_shipping_account_checked_at', 'do_shipping_account_checked_by_id',
                    'do_shipping_account_status', 'do_paid_by_customer_remark',
                ] as $col) {
                    if (Schema::hasColumn('shipments', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('do_extensions');
        Schema::dropIfExists('client_shipping_accounts');
        Schema::dropIfExists('shipment_step_logs');
    }
};
