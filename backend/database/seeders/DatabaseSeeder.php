<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(CoreRoleSeeder::class);
        $this->call(ExperimentalRoleSeeder::class);
        $this->call(OfficialScriptImagesSeeder::class);
        $this->call(FabledBootleggerSeeder::class);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
            $this->call(CommunityScriptSeeder::class);
        }
    }
}
