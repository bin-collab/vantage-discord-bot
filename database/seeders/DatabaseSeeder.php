<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            PartnerLevelSeeder::class,
            ModerationSeeder::class,
            KnowledgeAndTicketSeeder::class,
        ]);

        if (User::query()->doesntExist()) {
            $admin = User::factory()->create([
                'name' => 'Owner Admin',
                'email' => 'admin@example.com',
            ]);

            $this->call(RbacSeeder::class);
            $admin->refresh();
        }
    }
}
