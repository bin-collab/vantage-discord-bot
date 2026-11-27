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
        Schema::create('activity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('discord_servers')->nullOnDelete();
            $table->string('channel_id', 32)->nullable()->index();
            $table->string('discord_user_id', 32)->index();
            $table->string('event_type', 48)->index();
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->json('metadata_json')->nullable();
        });

        Schema::create('daily_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('discord_servers')->nullOnDelete();
            $table->date('metric_date');
            $table->unsignedInteger('dau')->default(0);
            $table->unsignedInteger('new_members')->default(0);
            $table->unsignedInteger('messages_count')->default(0);
            $table->unsignedInteger('ai_questions_count')->default(0);
            $table->unsignedInteger('ai_escalated_count')->default(0);
            $table->unsignedInteger('tickets_created_count')->default(0);
            $table->float('avg_first_response_minutes')->nullable();
            $table->unsignedInteger('moderation_events_count')->default(0);
            $table->timestamps();

            $table->unique(['server_id', 'metric_date'], 'daily_analytics_server_date_unique');
        });

        Schema::create('monthly_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->nullable()->constrained('discord_servers')->nullOnDelete();
            $table->string('report_month', 7);
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedInteger('mau')->default(0);
            $table->float('avg_dau')->default(0);
            $table->unsignedInteger('new_members')->default(0);
            $table->unsignedInteger('messages_count')->default(0);
            $table->float('avg_first_response_minutes')->nullable();
            $table->float('avg_resolution_minutes')->nullable();
            $table->unsignedInteger('ai_questions_count')->default(0);
            $table->float('ai_escalation_rate')->nullable();
            $table->unsignedInteger('webinars_count')->default(0);
            $table->unsignedInteger('webinar_registrations_count')->default(0);
            $table->unsignedInteger('webinar_attendances_count')->default(0);
            $table->float('webinar_attendance_rate')->nullable();
            $table->unsignedInteger('moderation_events_count')->default(0);
            $table->json('top_faqs_json')->nullable();
            $table->json('unresolved_questions_json')->nullable();
            $table->json('channel_breakdown_json')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'report_month'], 'monthly_reports_server_month_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monthly_reports');
        Schema::dropIfExists('daily_analytics');
        Schema::dropIfExists('activity_events');
    }
};
