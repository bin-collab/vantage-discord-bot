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
        Schema::create('partner_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 32)->unique();
            $table->text('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('level_role_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('discord_servers')->cascadeOnDelete();
            $table->foreignId('partner_level_id')->constrained('partner_levels')->cascadeOnDelete();
            $table->foreignId('discord_role_id')->constrained('discord_roles')->cascadeOnDelete();
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->unique(['server_id', 'partner_level_id', 'discord_role_id'], 'level_role_unique');
        });

        Schema::create('channel_access_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discord_channel_id')->constrained('discord_channels')->cascadeOnDelete();
            $table->foreignId('partner_level_id')->constrained('partner_levels')->cascadeOnDelete();
            $table->string('access_mode', 16)->default('none');
            $table->string('sync_status', 32)->default('pending')->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['discord_channel_id', 'partner_level_id'], 'channel_level_unique');
        });

        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('discord_servers')->cascadeOnDelete();
            $table->string('discord_user_id', 32);
            $table->string('username');
            $table->string('global_name')->nullable();
            $table->string('nickname')->nullable();
            $table->string('avatar_hash')->nullable();
            $table->foreignId('partner_level_id')->nullable()->constrained('partner_levels')->nullOnDelete();
            $table->string('verification_status', 32)->default('unverified')->index();
            $table->string('member_status', 32)->default('active')->index();
            $table->json('discord_role_ids')->nullable();
            $table->string('sync_status', 32)->default('synced')->index();
            $table->text('sync_error')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'discord_user_id'], 'partners_server_user_unique');
        });

        Schema::create('partner_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('discord_user_id', 32)->index();
            $table->string('verification_type', 32)->default('manual');
            $table->string('status', 32)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partner_verifications');
        Schema::dropIfExists('partners');
        Schema::dropIfExists('channel_access_rules');
        Schema::dropIfExists('level_role_mappings');
        Schema::dropIfExists('partner_levels');
    }
};
