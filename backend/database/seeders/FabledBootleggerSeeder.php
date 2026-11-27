<?php

namespace Database\Seeders;

use App\Models\Fabled;
use Illuminate\Database\Seeder;

class FabledBootleggerSeeder extends Seeder
{
    public function run(): void
    {
        Fabled::query()
            ->whereIn('name', ['Бутлегер', 'Bootlegger', 'Контрабандист'])
            ->update([
                'name' => 'Контрабандист',
                'image' => '/images/fabled/bootlegger.webp',
                'description' => 'В этом сценарии есть авторские персонажи или правила.',
                'type' => Fabled::TYPE_STORYTELLER,
            ]);

        Fabled::query()->updateOrCreate(
            ['image' => '/images/fabled/bootlegger.webp'],
            [
                'name' => 'Контрабандист',
                'description' => 'В этом сценарии есть авторские персонажи или правила.',
                'type' => Fabled::TYPE_STORYTELLER,
            ],
        );
    }
}
