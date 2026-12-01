<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('erp_notifications')) {
            Schema::create('erp_notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('user_id')->constrained('users')->onDelete('cascade');
                $table->string('kind')->index();
                $table->string('channel')->default('IN_APP');
                $table->foreignUuid('shipment_id')->nullable()->constrained('shipments')->onDelete('cascade');
                $table->string('title')->nullable();
                $table->text('body')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_notifications');
    }
};
