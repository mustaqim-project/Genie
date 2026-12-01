<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('do_documents')) {
            Schema::create('do_documents', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('shipment_id')->index();
                $table->string('title', 180);
                $table->string('original_filename', 255);
                $table->string('file_path', 255);
                $table->string('mime_type', 100)->nullable();
                $table->unsignedInteger('file_size_kb')->default(0);
                $table->uuid('uploaded_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('do_payment_requests')) {
            Schema::create('do_payment_requests', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('shipment_id')->index();
                $table->string('request_no', 60)->unique();
                $table->string('payment_option', 30)->default('FINANCE_PAY')->index();
                $table->decimal('amount_idr', 18, 2)->default(0);
                $table->string('vendor_name', 160)->nullable();
                $table->string('bank_account_info', 255)->nullable();
                $table->string('invoice_file_path', 255)->nullable();
                $table->string('proof_file_path', 255)->nullable();
                $table->string('status', 30)->default('PENDING')->index();
                $table->text('notes')->nullable();
                $table->uuid('requested_by_user_id')->nullable();
                $table->uuid('approved_by_user_id')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('do_payment_requests');
        Schema::dropIfExists('do_documents');
    }
};
