<?php

namespace Database\Seeders;

use App\Models\Room;
use App\Models\Script;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('Демоданные предназначены только для APP_ENV=local.');
        }

        DB::transaction(function (): void {
            $scripts = Script::query()->orderBy('id')->limit(3)->get();
            if ($scripts->isEmpty()) {
                throw new \RuntimeException('Сначала выполните миграции со сценариями.');
            }

            foreach ($scripts as $index => $script) {
                $host = User::query()->firstOrCreate(
                    ['email' => $index === 0 ? 'test@example.com' : 'storyteller'.($index + 1).'@example.com'],
                    ['name' => 'Рассказчик '.($index + 1), 'password' => 'password'],
                );

                if ($index === 0 && $host->wasRecentlyCreated) {
                    $host->forceFill(['site_role' => 'admin'])->save();
                }

                $room = Room::withTrashed()->firstOrCreate(
                    ['identifier' => ['demo-trouble-brewing', 'demo-bad-moon-rising', 'demo-sects-and-violets'][$index]],
                    [
                        'type' => Room::TYPE_PUBLIC,
                        'status' => Room::STATUS_WAIT_START,
                        'script_id' => $script->id,
                        'creator_id' => $host->id,
                        'table_seat_ids' => range(1, 12),
                    ],
                );

                // Повторный запуск не меняет уже начатые игры и места пользователей.
                if (! $room->wasRecentlyCreated) {
                    continue;
                }

                if ($host->room_id === null) {
                    $host->update(['room_id' => $room->id, 'table_seat' => 'storyteller']);
                }

                if ($index !== 0) {
                    continue;
                }

                foreach (['Алиса', 'Борис', 'Вера', 'Глеб', 'Дарья', 'Егор', 'Женя'] as $seat => $name) {
                    User::query()->firstOrCreate(
                        ['email' => 'player'.($seat + 1).'@example.com'],
                        [
                            'name' => $name,
                            'password' => 'password',
                            'room_id' => $room->id,
                            'table_seat' => 'seat-'.($seat + 1),
                        ],
                    );
                }
            }
        });
    }
}
