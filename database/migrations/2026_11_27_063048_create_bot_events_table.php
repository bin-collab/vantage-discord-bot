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
        Schema::create('bot_events', function (Blueprint $table) {
            $table->id();
            $table->string('guild_id', 32)->nullable()->index();
            $table->string('event_type', 64)->index();
            $table->string('status', 32)->default('ok')->index();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bot_events');
    }
};
