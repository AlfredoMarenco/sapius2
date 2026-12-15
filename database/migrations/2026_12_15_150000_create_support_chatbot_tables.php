<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('support_kb_articles')) {
            Schema::create('support_kb_articles', function (Blueprint $table) {
                $table->id();
                $table->string('slug')->unique();
                $table->string('category')->default('general')->index();
                $table->string('title');
                $table->text('keywords')->nullable();
                $table->longText('content');
                $table->string('action_label')->nullable();
                $table->string('action_url')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_conversations')) {
            Schema::create('support_conversations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title')->nullable();
                $table->string('status')->default('active')->index();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_messages')) {
            Schema::create('support_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')
                    ->constrained('support_conversations')
                    ->cascadeOnDelete();
                $table->string('sender_type')->default('student');
                $table->unsignedBigInteger('sender_user_id')->nullable();
                $table->text('content');
                $table->string('provider')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_tickets')) {
            Schema::create('support_tickets', function (Blueprint $table) {
                $table->id();
                $table->string('folio')->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->foreignId('conversation_id')
                    ->nullable()
                    ->constrained('support_conversations')
                    ->nullOnDelete();
                $table->string('category')->default('general');
                $table->string('subject');
                $table->text('description');
                $table->string('status')->default('open')->index();
                $table->string('priority')->default('normal');
                $table->unsignedBigInteger('assigned_admin_id')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('last_reply_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_ticket_replies')) {
            Schema::create('support_ticket_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ticket_id')
                    ->constrained('support_tickets')
                    ->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->boolean('is_admin')->default(false);
                $table->text('message');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_replies');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_conversations');
        Schema::dropIfExists('support_kb_articles');
    }
};
