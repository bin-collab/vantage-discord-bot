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
        Schema::table('discord_servers', function (Blueprint $table) {
            $table->string('compliance_channel_id', 32)->nullable()->after('member_count');
        });

        Schema::create('moderation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('rule_type', 64)->index();
            $table->text('description')->nullable();
            $table->json('conditions_json')->nullable();
            $table->json('actions_json')->nullable();
            $table->string('risk_level', 32)->default('medium')->index();
            $table->unsignedInteger('priority')->default(100)->index();
            $table->boolean('is_enabled')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('moderation_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->nullable()->constrained('moderation_rules')->nullOnDelete();
            $table->string('category', 64)->index();
            $table->string('keyword');
            $table->string('match_type', 32)->default('contains');
            $table->boolean('is_enabled')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('moderation_allowlists', function (Blueprint $table) {
            $table->id();
            $table->string('allow_type', 32)->index();
            $table->string('value')->index();
            $table->text('notes')->nullable();
            $table->boolean('is_enabled')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('moderation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('discord_servers')->cascadeOnDelete();
            $table->string('channel_id', 32)->index();
            $table->string('discord_user_id', 32)->index();
            $table->string('username')->nullable();
            $table->string('discord_message_id', 32)->nullable();
            $table->foreignId('rule_id')->nullable()->constrained('moderation_rules')->nullOnDelete();
            $table->text('matched_content');
            $table->json('matched_terms_json')->nullable();
            $table->string('risk_level', 32)->index();
            $table->string('action_taken', 128);
            $table->string('review_status', 32)->default('pending')->index();
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('compliance_notified_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('moderation_events');
        Schema::dropIfExists('moderation_allowlists');
        Schema::dropIfExists('moderation_keywords');
        Schema::dropIfExists('moderation_rules');

        Schema::table('discord_servers', function (Blueprint $table) {
            $table->dropColumn('compliance_channel_id');
        });
    }
};
