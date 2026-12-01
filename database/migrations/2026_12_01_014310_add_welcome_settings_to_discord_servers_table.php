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
            $table->boolean('welcome_enabled')->default(false)->after('compliance_channel_id');
            $table->string('welcome_channel_id', 32)->nullable()->after('welcome_enabled');
            $table->text('welcome_message')->nullable()->after('welcome_channel_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('discord_servers', function (Blueprint $table) {
            $table->dropColumn([
                'welcome_enabled',
                'welcome_channel_id',
                'welcome_message',
            ]);
        });
    }
};
