<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 150);
            $table->string('category', 30)->default('general');
            $table->string('status', 20)->default('open');
            $table->boolean('ai_enabled')->default(false);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 120);
            $table->string('created_by_email')->nullable();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assigned_to_name', 120)->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->string('escalation_reason', 255)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'last_message_at'], 'support_conversations_tenant_status_last_index');
            $table->index(['tenant_id', 'assigned_to_user_id', 'status'], 'support_conversations_tenant_assignee_index');
            $table->index(['status', 'assigned_to_user_id', 'last_message_at'], 'support_conversations_status_assignee_index');
        });

        Schema::create('support_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('support_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('sender_type', 20);
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_name', 120);
            $table->string('sender_email')->nullable();
            $table->string('sender_role_label', 50)->nullable();
            $table->text('body')->nullable();
            $table->timestamps();

            $table->index(['support_conversation_id', 'id'], 'support_messages_conversation_id_index');
            $table->index(['tenant_id', 'created_at'], 'support_messages_tenant_created_index');
        });

        Schema::create('support_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('support_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('file_path');
            $table->timestamps();

            $table->index(['tenant_id', 'support_message_id'], 'support_attachments_tenant_message_index');
        });

        Schema::create('support_conversation_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('support_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'user_id', 'support_conversation_id'],
                'support_conversation_reads_unique',
            );
            $table->index(
                ['tenant_id', 'support_conversation_id'],
                'support_conversation_reads_conversation_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_conversation_reads');
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_conversations');
    }
};
