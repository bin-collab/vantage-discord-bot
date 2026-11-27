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
        Schema::create('discord_servers', function (Blueprint $table) {
            $table->id();
            $table->string('guild_id', 32)->unique();
            $table->string('name');
            $table->string('icon_hash')->nullable();
            $table->unsignedInteger('member_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('discord_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('discord_servers')->cascadeOnDelete();
            $table->string('channel_id', 32)->unique();
            $table->string('parent_id', 32)->nullable()->index();
            $table->string('name');
            $table->string('channel_type', 32)->default('text')->index();
            $table->text('topic')->nullable();
            $table->integer('position')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('discord_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('discord_servers')->cascadeOnDelete();
            $table->string('role_id', 32)->unique();
            $table->string('name');
            $table->unsignedInteger('color')->default(0);
            $table->integer('position')->default(0);
            $table->boolean('is_managed')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('discord_roles');
        Schema::dropIfExists('discord_channels');
        Schema::dropIfExists('discord_servers');
    }
};
