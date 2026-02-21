<?php

namespace App\Console\Commands;

use App\Models\Room;
use Illuminate\Console\Command;

class DeleteClosedRoomsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rooms:delete-closed {--dry-run : Показать количество комнат без удаления}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Удалить (soft delete) комнаты, у которых наступил срок закрытия';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $query = Room::query()
            ->whereNotNull('closed_at')
            ->where('closed_at', '<=', now());

        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info('Нет комнат для удаления.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("К удалению запланировано комнат: {$count}.");

            return self::SUCCESS;
        }

        $deleted = $query->delete();

        $this->info("Удалено комнат: {$deleted}.");

        return self::SUCCESS;
    }
}

