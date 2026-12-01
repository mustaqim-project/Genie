<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique(); // finance, document, traffic, hrm, do
            $table->string('name', 120);
            $table->string('email_address', 190);
            $table->string('display_name', 190);
            $table->string('reply_to', 190)->nullable();
            $table->text('signature_html')->nullable();
            $table->uuid('default_template_id')->nullable();
            $table->string('required_permission', 80)->default('crm.view');

            // Outbound SMTP
            $table->boolean('is_custom_smtp')->default(false);
            $table->string('smtp_host', 190)->nullable();
            $table->unsignedInteger('smtp_port')->default(587);
            $table->string('smtp_encryption', 16)->default('tls'); // tls, ssl, none
            $table->string('smtp_username', 190)->nullable();
            $table->text('smtp_password')->nullable(); // encrypted cast
            $table->unsignedInteger('smtp_timeout')->default(15);

            // Inbound IMAP
            $table->boolean('is_imap_enabled')->default(false);
            $table->string('imap_host', 190)->nullable();
            $table->unsignedInteger('imap_port')->default(993);
            $table->string('imap_encryption', 16)->default('ssl'); // ssl, tls, none
            $table->string('imap_username', 190)->nullable();
            $table->text('imap_password')->nullable(); // encrypted cast
            $table->string('imap_inbox_folder', 100)->default('INBOX');
            $table->string('imap_sent_folder', 100)->default('Sent');
            $table->unsignedInteger('imap_timeout')->default(15);

            // Governance & Health
            $table->boolean('is_active')->default(true);
            $table->string('connection_status', 32)->default('UNCONFIGURED'); // UNCONFIGURED, HEALTHY, ERROR
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('last_received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('email_account_id')->constrained('email_accounts')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('direction', 16)->default('OUTBOUND'); // INBOUND, OUTBOUND
            $table->string('folder', 32)->default('sent'); // inbox, sent, drafts, archive, trash, spam
            $table->string('status', 24)->default('SENT'); // DRAFT, QUEUED, SENT, FAILED, RECEIVED
            $table->string('imap_uid', 100)->nullable();
            $table->string('imap_folder', 100)->nullable();

            // RFC 5322 Threading Headers
            $table->string('message_id', 255)->nullable()->index();
            $table->string('in_reply_to', 255)->nullable()->index();
            $table->text('references_header')->nullable();
            $table->string('thread_id', 64)->nullable();

            // Envelope & Body
            $table->string('from_address', 190);
            $table->string('from_name', 190)->nullable();
            $table->string('reply_to', 190)->nullable();
            $table->json('to_addresses')->nullable();
            $table->json('cc_addresses')->nullable();
            $table->json('bcc_addresses')->nullable();
            $table->string('subject', 500)->nullable();
            $table->longText('body_html')->nullable();
            $table->longText('body_text')->nullable();
            $table->string('snippet', 400)->nullable();

            // Flags & Contextual Links
            $table->boolean('is_read')->default(false);
            $table->boolean('is_starred')->default(false);
            $table->boolean('is_flagged')->default(false);
            $table->boolean('has_attachments')->default(false);
            $table->string('linked_module', 50)->nullable();
            $table->string('linkable_type', 190)->nullable();
            $table->string('linkable_id', 64)->nullable();
            $table->uuid('template_id')->nullable();

            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('error_message')->nullable();
            $table->json('headers_json')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['email_account_id', 'folder', 'created_at'], 'idx_em_acc_folder_created');
            $table->index(['email_account_id', 'imap_uid'], 'idx_em_acc_imap_uid');
            $table->index(['thread_id', 'created_at'], 'idx_em_thread_created');
            $table->index(['linkable_type', 'linkable_id'], 'idx_em_linkable');
        });

        Schema::create('email_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('email_message_id')->constrained('email_messages')->cascadeOnDelete();
            $table->string('filename', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('storage_disk', 32)->default('private');
            $table->string('storage_path', 500);
            $table->string('content_id', 190)->nullable();
            $table->boolean('is_inline')->default(false);
            $table->timestamps();
        });

        Schema::create('email_automation_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 190);
            $table->string('code', 80)->unique();
            $table->string('source_module', 50); // finance, document, traffic, hrm, do
            $table->string('trigger_event', 100);
            $table->foreignUuid('email_account_id')->constrained('email_accounts')->cascadeOnDelete();
            $table->uuid('template_id')->nullable();
            $table->json('conditions_json')->nullable();
            $table->string('recipient_mode', 40)->default('entity_contact'); // entity_contact, custom, role
            $table->json('custom_recipients')->nullable();
            $table->json('cc_recipients')->nullable();
            $table->json('bcc_recipients')->nullable();
            $table->unsignedInteger('delay_minutes')->default(0);
            $table->boolean('requires_approval')->default(false);
            $table->boolean('is_active')->default(false); // Fail-safe: inactive by default
            $table->unsignedInteger('max_retries')->default(3);
            $table->unsignedInteger('rate_limit_per_hour')->default(60);
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_automation_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rule_id')->constrained('email_automation_rules')->cascadeOnDelete();
            $table->foreignUuid('email_message_id')->nullable()->constrained('email_messages')->nullOnDelete();
            $table->string('event_key', 120)->nullable();
            $table->string('idempotency_key', 190)->unique();
            $table->string('recipient', 190)->nullable();
            $table->string('status', 32)->default('SENT'); // SENT, PENDING_APPROVAL, SKIPPED, FAILED
            $table->unsignedInteger('attempts')->default(1);
            $table->text('error_message')->nullable();
            $table->json('payload_snapshot')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['rule_id', 'status', 'created_at'], 'idx_eal_rule_status_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_automation_logs');
        Schema::dropIfExists('email_automation_rules');
        Schema::dropIfExists('email_attachments');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_accounts');
    }
};
