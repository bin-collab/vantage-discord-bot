<?php

use App\Enums\ModerationRuleType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('moderation_rule_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 100);
            $table->string('color', 32)->default('gray');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now()->utc();
        $rows = array_map(
            fn (ModerationRuleType $type): array => [
                'code' => $type->value,
                'name' => $type->label(),
                'color' => $type->color(),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ModerationRuleType::cases(),
        );

        DB::table('moderation_rule_types')->insertOrIgnore($rows);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('moderation_rule_types');
    }
};
