<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_tax_invoices')) {
            return;
        }

        Schema::create('project_tax_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shipment_id')->nullable()->constrained('shipments')->nullOnDelete();
            $table->foreignUuid('client_invoice_id')->nullable()->constrained('client_invoices')->nullOnDelete();
            $table->string('tax_direction', 20)->default('KELUARAN'); // KELUARAN | MASUKAN
            $table->string('faktur_kode_transaksi', 10)->default('04'); // 04 = DPP Nilai Lain PMK 71/2022
            $table->string('nomor_faktur_pajak', 64)->nullable();
            $table->date('tanggal_faktur')->nullable();
            $table->string('masa_pajak', 10)->nullable(); // YYYY-MM
            $table->unsignedSmallInteger('tahun_pajak')->nullable();
            $table->string('npwp_lawan_transaksi', 32)->nullable();
            $table->string('nama_lawan_transaksi', 160)->nullable();
            $table->decimal('dpp_idr', 18, 2)->default(0);
            $table->decimal('dpp_nilai_lain_idr', 18, 2)->default(0);
            $table->decimal('ppn_idr', 18, 2)->default(0);
            $table->decimal('ppnbm_idr', 18, 2)->default(0);
            $table->string('reporting_status', 30)->default('DRAFT'); // DRAFT | READY_UPLOAD | UPLOADED_CORETAX | APPROVED_DJP | REPORTED_SPT | REPLACED
            $table->timestamp('reported_at')->nullable();
            $table->string('coretax_reference', 120)->nullable();
            $table->string('efaktur_file_path', 255)->nullable();
            $table->string('efaktur_file_name', 255)->nullable();
            $table->string('efaktur_mime_type', 120)->nullable();
            $table->unsignedInteger('efaktur_file_size_kb')->nullable();
            $table->json('coretax_parsed_meta')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['shipment_id', 'tax_direction']);
            $table->index(['reporting_status', 'masa_pajak']);
            $table->index('nomor_faktur_pajak');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_tax_invoices');
    }
};
