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
            $table->string('welcome_delivery_mode', 32)->default('channel')->after('welcome_enabled');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('discord_servers', function (Blueprint $table) {
            $table->dropColumn('welcome_delivery_mode');
        });
    }
};
