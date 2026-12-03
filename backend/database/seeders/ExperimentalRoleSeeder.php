<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class ExperimentalRoleSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('resources/roles/experimental-roles.json');
        if (! is_file($path)) {
            return;
        }

        $roles = json_decode((string) file_get_contents($path), true);
        if (! is_array($roles)) {
            return;
        }

        foreach ($roles as $role) {
            if (! is_array($role) || empty($role['code'])) {
                continue;
            }

            Role::query()->updateOrCreate(
                ['code' => $role['code']],
                [
                    'name' => $role['name'],
                    'team' => $role['team'],
                    'edition' => $role['edition'],
                    'alignment' => $role['alignment'],
                    'description' => $role['description'],
                    'image' => $role['image'],
                    'image_good' => $role['image_good'] ?? null,
                    'image_evil' => $role['image_evil'] ?? null,
                    'first_night' => $role['first_night'] ?? null,
                    'first_night_reminder' => $role['first_night_reminder'] ?? null,
                    'other_night' => $role['other_night'] ?? null,
                    'other_night_reminder' => $role['other_night_reminder'] ?? null,
                    'reminders' => $role['reminders'] ?? null,
                    'reminders_global' => $role['reminders_global'] ?? null,
                    'setup' => (bool) ($role['setup'] ?? false),
                    'special' => $role['special'] ?? null,
                ],
            );
        }
    }
}
