<?php

namespace Database\Seeders;

use App\Models\Script;
use Illuminate\Database\Seeder;

class OfficialScriptImagesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Назревающая беда' => '/images/scripts/trouble-brewing.png',
            'Восход кровавой луны' => '/images/scripts/bad-moon-rising.png',
            'Секты и Фиалки' => '/images/scripts/sects-and-violets.png',
        ] as $name => $image) {
            Script::query()
                ->whereNull('creator_id')
                ->where('name', $name)
                ->update(['image' => $image]);
        }
    }
}
