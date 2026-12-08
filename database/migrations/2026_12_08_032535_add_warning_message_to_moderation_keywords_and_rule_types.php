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
        Schema::table('moderation_keywords', function (Blueprint $table) {
            $table->text('warning_message')->nullable()->after('match_type');
        });

        Schema::table('moderation_rule_types', function (Blueprint $table) {
            $table->text('warning_message')->nullable()->after('color');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('moderation_keywords', function (Blueprint $table) {
            $table->dropColumn('warning_message');
        });

        Schema::table('moderation_rule_types', function (Blueprint $table) {
            $table->dropColumn('warning_message');
        });
    }
};
