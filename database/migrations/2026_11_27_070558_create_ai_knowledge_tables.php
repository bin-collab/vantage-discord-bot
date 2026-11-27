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
        Schema::create('knowledge_bases', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 64)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('knowledge_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_base_id')->constrained('knowledge_bases')->cascadeOnDelete();
            $table->string('title');
            $table->string('file_path')->nullable();
            $table->string('file_type', 32)->default('manual');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->longText('raw_content')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('processing_status', 32)->default('pending')->index();
            $table->text('processing_error')->nullable();
            $table->boolean('is_approved')->default(false)->index();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('knowledge_documents')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'chunk_index']);
        });

        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('provider_name', 64)->default('OpenAI Compatible');
            $table->string('base_url');
            $table->text('api_key_encrypted')->nullable();
            $table->string('model', 128);
            $table->text('system_prompt')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('discord_servers')->nullOnDelete();
            $table->string('channel_id', 32)->nullable()->index();
            $table->string('discord_user_id', 32)->index();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->text('question');
            $table->longText('answer')->nullable();
            $table->string('decision_type', 48)->index();
            $table->float('confidence')->nullable();
            $table->json('sources_json')->nullable();
            $table->unsignedBigInteger('escalated_ticket_id')->nullable()->index();
            $table->tinyInteger('feedback_rating')->nullable();
            $table->string('model_used', 128)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('ai_settings');
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('knowledge_documents');
        Schema::dropIfExists('knowledge_bases');
    }
};
