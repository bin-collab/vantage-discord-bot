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
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 64)->unique();
            $table->string('category', 64)->default('announcement');
            $table->text('content');
            $table->json('embed_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('scheduled_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('discord_servers')->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->string('title');
            $table->text('content');
            $table->json('embed_json')->nullable();
            $table->boolean('should_pin')->default(false);
            $table->boolean('unpin_previous')->default(false);
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->string('status', 32)->default('draft')->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('scheduled_message_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_message_id')->constrained('scheduled_messages')->cascadeOnDelete();
            $table->foreignId('discord_channel_id')->constrained('discord_channels')->cascadeOnDelete();
            $table->string('delivery_status', 32)->default('pending')->index();
            $table->string('discord_message_id', 32)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['scheduled_message_id', 'discord_channel_id'], 'scheduled_target_unique');
        });

        Schema::create('webinars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('discord_servers')->nullOnDelete();
            $table->foreignId('announce_channel_id')->nullable()->constrained('discord_channels')->nullOnDelete();
            $table->string('title');
            $table->string('speaker')->nullable();
            $table->text('description')->nullable();
            $table->string('meeting_url')->nullable();
            $table->string('recording_url')->nullable();
            $table->text('summary')->nullable();
            $table->timestamp('start_at')->index();
            $table->timestamp('end_at')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->string('status', 32)->default('scheduled')->index();
            $table->timestamp('reminded_24h_at')->nullable();
            $table->timestamp('reminded_1h_at')->nullable();
            $table->timestamp('started_notified_at')->nullable();
            $table->timestamp('recap_published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('webinar_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webinar_id')->constrained('webinars')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->string('discord_user_id', 32);
            $table->string('username')->nullable();
            $table->string('source', 32)->default('discord');
            $table->timestamp('registered_at')->useCurrent();
            $table->timestamps();

            $table->unique(['webinar_id', 'discord_user_id'], 'webinar_reg_unique');
        });

        Schema::create('webinar_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webinar_id')->constrained('webinars')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->string('discord_user_id', 32);
            $table->string('source', 32)->default('checkin');
            $table->boolean('attended')->default(true);
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();

            $table->unique(['webinar_id', 'discord_user_id'], 'webinar_att_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webinar_attendances');
        Schema::dropIfExists('webinar_registrations');
        Schema::dropIfExists('webinars');
        Schema::dropIfExists('scheduled_message_targets');
        Schema::dropIfExists('scheduled_messages');
        Schema::dropIfExists('message_templates');
    }
};
