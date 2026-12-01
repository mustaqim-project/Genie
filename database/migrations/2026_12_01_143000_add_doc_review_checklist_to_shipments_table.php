<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('shipments', 'doc_review_checklist')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->json('doc_review_checklist')->nullable()->after('doc_review_revision');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipments', 'doc_review_checklist')) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->dropColumn('doc_review_checklist');
            });
        }
    }
};
