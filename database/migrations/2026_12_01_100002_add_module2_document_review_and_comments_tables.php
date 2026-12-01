<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                if (!Schema::hasColumn('shipments', 'doc_review_status')) {
                    $table->string('doc_review_status', 30)->default('PENDING')->after('status_tahap')->index();
                }
                if (!Schema::hasColumn('shipments', 'doc_review_approved_by_type')) {
                    $table->string('doc_review_approved_by_type', 30)->nullable()->after('doc_review_status');
                }
                if (!Schema::hasColumn('shipments', 'doc_review_approved_by_name')) {
                    $table->string('doc_review_approved_by_name', 120)->nullable()->after('doc_review_approved_by_type');
                }
                if (!Schema::hasColumn('shipments', 'doc_review_approved_at')) {
                    $table->timestamp('doc_review_approved_at')->nullable()->after('doc_review_approved_by_name');
                }
                if (!Schema::hasColumn('shipments', 'doc_review_sent_at')) {
                    $table->timestamp('doc_review_sent_at')->nullable()->after('doc_review_approved_at');
                }
                if (!Schema::hasColumn('shipments', 'doc_review_revision')) {
                    $table->unsignedInteger('doc_review_revision')->default(1)->after('doc_review_sent_at');
                }
            });
        }

        if (!Schema::hasTable('document_review_comments')) {
            Schema::create('document_review_comments', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('shipment_id')->index();
                $table->uuid('ceisa_document_id')->nullable()->index();
                $table->string('document_kind', 10)->default('PIB');
                $table->unsignedInteger('revision_no')->default(1);
                $table->string('section_key', 60);
                $table->string('side', 10)->default('left');
                $table->uuid('shipment_item_id')->nullable()->index();
                $table->string('field_label', 120)->nullable();
                $table->string('author_type', 20)->default('STAFF');
                $table->string('author_name', 120);
                $table->uuid('user_id')->nullable();
                $table->text('comment');
                $table->string('status', 20)->default('OPEN');
                $table->timestamp('resolved_at')->nullable();
                $table->string('resolved_by_name', 120)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_review_comments');

        if (Schema::hasTable('shipments')) {
            if (Schema::hasColumn('shipments', 'doc_review_status')) {
                try {
                    Schema::table('shipments', fn (Blueprint $table) => $table->dropIndex(['doc_review_status']));
                } catch (\Throwable) {
                }
            }
            foreach ([
                'doc_review_status',
                'doc_review_approved_by_type',
                'doc_review_approved_by_name',
                'doc_review_approved_at',
                'doc_review_sent_at',
                'doc_review_revision',
            ] as $col) {
                if (Schema::hasColumn('shipments', $col)) {
                    Schema::table('shipments', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
    }
};
