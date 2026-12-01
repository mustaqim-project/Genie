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
        if (!Schema::hasTable('ceisa_references')) {
            Schema::create('ceisa_references', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('category', 40);
                $table->string('code', 20);
                $table->string('name', 255);
                $table->json('meta')->nullable();
                $table->string('version', 30)->default('CEISA40_2026');
                $table->string('source', 50)->default('DJBC_OPENAPI');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['category', 'code'], 'ceisa_ref_cat_code_unique');
                $table->index(['category', 'is_active'], 'ceisa_ref_cat_active_idx');
            });
        }

        if (!Schema::hasTable('ceisa_document_versions')) {
            Schema::create('ceisa_document_versions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('ceisa_document_id')->index();
                $table->string('nomor_aju', 26)->index();
                $table->unsignedInteger('version_number');
                $table->string('action_type', 40);
                $table->text('reason')->nullable();
                $table->string('status_before', 30)->nullable();
                $table->string('status_after', 30)->nullable();
                $table->string('payload_sha256', 64);
                $table->longText('payload_snapshot');
                $table->longText('ceisa_payload_snapshot')->nullable();
                $table->uuid('actor_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('ceisa_aju_sequences')) {
            Schema::create('ceisa_aju_sequences', function (Blueprint $table) {
                $table->string('prefix', 20)->primary();
                $table->unsignedBigInteger('last_seq')->default(0);
                $table->timestamp('updated_at')->nullable();
            });
        }

        Schema::table('ceisa_documents', function (Blueprint $table) {
            if (!Schema::hasColumn('ceisa_documents', 'ceisa_header_id')) {
                $table->string('ceisa_header_id', 100)->nullable()->after('nomor_daftar');
            }
            if (!Schema::hasColumn('ceisa_documents', 'version_number')) {
                $table->unsignedInteger('version_number')->default(1)->after('is_schema_valid');
            }
            if (!Schema::hasColumn('ceisa_documents', 'payload_sha256')) {
                $table->string('payload_sha256', 64)->nullable()->after('version_number');
            }
            if (!Schema::hasColumn('ceisa_documents', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('payload_sha256');
            }
            if (!Schema::hasColumn('ceisa_documents', 'submitted_by')) {
                $table->uuid('submitted_by')->nullable()->after('submitted_at');
            }
            if (!Schema::hasColumn('ceisa_documents', 'retry_count')) {
                $table->unsignedInteger('retry_count')->default(0)->after('submitted_by');
            }
            if (!Schema::hasColumn('ceisa_documents', 'last_correlation_id')) {
                $table->string('last_correlation_id', 64)->nullable()->after('retry_count');
            }
        });

        Schema::table('ceisa_api_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('ceisa_api_logs', 'correlation_id')) {
                $table->string('correlation_id', 64)->nullable()->after('nomor_aju')->index();
            }
            if (!Schema::hasColumn('ceisa_api_logs', 'actor_id')) {
                $table->uuid('actor_id')->nullable()->after('correlation_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ceisa_document_versions');
        Schema::dropIfExists('ceisa_aju_sequences');
        Schema::dropIfExists('ceisa_references');

        Schema::table('ceisa_documents', function (Blueprint $table) {
            foreach (['ceisa_header_id', 'version_number', 'payload_sha256', 'submitted_at', 'submitted_by', 'retry_count', 'last_correlation_id'] as $col) {
                if (Schema::hasColumn('ceisa_documents', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('ceisa_api_logs', function (Blueprint $table) {
            if (Schema::hasColumn('ceisa_api_logs', 'correlation_id')) {
                try {
                    $table->dropIndex(['correlation_id']);
                } catch (\Throwable) {
                    // ignore if already dropped
                }
            }
            foreach (['correlation_id', 'actor_id'] as $col) {
                if (Schema::hasColumn('ceisa_api_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
