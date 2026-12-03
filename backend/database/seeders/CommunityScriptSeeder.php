<?php

namespace Database\Seeders;

use App\Models\Script;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class CommunityScriptSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Демонстрационные сценарии предназначены только для APP_ENV=local.');
        }

        $examples = [
            [
                'email' => 'test@example.com',
                'author' => 'Рассказчик 1',
                'name' => 'Тени у колокольни',
                'source' => 'Назревающая беда',
                'description' => 'Авторская история о небольшом городке, где каждая улика ведёт к колокольне, а доверие становится редкостью.',
                'color' => '#8c6cbd',
            ],
            [
                'email' => 'storyteller2@example.com',
                'author' => 'Рассказчик 2',
                'name' => 'Последний паром',
                'source' => 'Восход кровавой луны',
                'description' => 'Ночная переправа задерживается, и жители острова пытаются понять, кто не переживёт следующую ночь.',
                'color' => '#d17b55',
            ],
            [
                'email' => 'storyteller3@example.com',
                'author' => 'Рассказчик 3',
                'name' => 'Сон под фиалками',
                'source' => 'Секты и Фиалки',
                'description' => 'Сны и пророчества переплетаются в истории, где даже самые убедительные сведения могут оказаться ловушкой.',
                'color' => '#7465b5',
            ],
        ];

        $seededScripts = [];

        foreach ($examples as $example) {
            $creator = User::query()->firstOrCreate(
                ['email' => $example['email']],
                ['name' => $example['author'], 'password' => 'password'],
            );

            $source = Script::query()
                ->whereNull('creator_id')
                ->where('name', $example['source'])
                ->first();

            if (! $source) {
                throw new RuntimeException('Не найден стандартный сценарий «'.$example['source'].'» для демонстрационных данных.');
            }

            $json = is_array($source->json) ? $source->json : [];
            if (isset($json[0]) && is_array($json[0])) {
                $json[0]['name'] = $example['name'];
                $json[0]['author'] = $creator->name;
            }

            $seededScripts[] = Script::query()->firstOrCreate(
                ['creator_id' => $creator->id, 'name' => $example['name']],
                [
                    'description' => $example['description'],
                    'image' => $source->image,
                    'cover_image' => $source->cover_image,
                    'color' => $example['color'],
                    'json' => $json,
                ],
            );
        }

        $authors = [
            'Александра Морозова', 'Илья Ветров', 'Мария Белова', 'Даниил Орлов',
            'Екатерина Лескова', 'Михаил Громов', 'Анна Северова', 'Роман Волков',
            'Полина Светлова', 'Лев Миронов', 'Виктория Сомова', 'Никита Зорин',
        ];
        $prefixes = ['Туманный', 'Забытый', 'Пепельный', 'Сонный', 'Последний', 'Северный', 'Лунный', 'Старый'];
        $places = ['Причал', 'Архив', 'Карнавал', 'Перевал', 'Театр', 'Маяк', 'Сад', 'Посёлок'];
        $sources = ['Назревающая беда', 'Восход кровавой луны', 'Секты и Фиалки'];
        $descriptions = [
            'Небольшое сообщество скрывает большую тайну. Ищи противоречия в рассказах жителей и не доверяй первой версии событий.',
            'Каждая ночь меняет расстановку сил. Игрокам придётся сопоставлять улики, пока город пытается пережить ещё один день.',
            'Сведения здесь редко бывают однозначными: проверяй источники, обсуждай догадки и следи за тем, кто меняет версию.',
            'Старые союзы дают трещину, а новые подозрения появляются быстрее ответов. Сможет ли город найти виновного вовремя?',
            'История для тех, кто любит рискованные решения, скрытые мотивы и разговоры, после которых доверять становится сложнее.',
        ];
        $colors = ['#6285b5', '#8c6cbd', '#c16f6d', '#4f9189', '#b27d4f', '#6d7fb0'];
        $authorUsers = [];

        foreach ($authors as $index => $name) {
            $authorUsers[] = User::query()->firstOrCreate(
                ['email' => sprintf('community.author%02d@example.com', $index + 1)],
                ['name' => $name, 'password' => 'password'],
            );
        }

        $generatedCount = 0;
        foreach ($prefixes as $prefix) {
            foreach ($places as $place) {
                if ($generatedCount >= 45) {
                    break 2;
                }

                $authorIndex = $generatedCount % count($authorUsers);
                $creator = $authorUsers[$authorIndex];
                $source = Script::query()
                    ->whereNull('creator_id')
                    ->where('name', $sources[$generatedCount % count($sources)])
                    ->first();

                if (! $source) {
                    throw new RuntimeException('Не найден стандартный сценарий для демонстрационной подборки.');
                }

                $name = $prefix.' '.$place;
                $json = is_array($source->json) ? $source->json : [];
                if (isset($json[0]) && is_array($json[0])) {
                    $json[0]['name'] = $name;
                    $json[0]['author'] = $creator->name;
                }

                $seededScripts[] = Script::query()->firstOrCreate(
                    ['creator_id' => $creator->id, 'name' => $name],
                    [
                        'description' => $descriptions[$generatedCount % count($descriptions)],
                        'image' => $source->image,
                        'cover_image' => $source->cover_image,
                        'color' => $colors[$generatedCount % count($colors)],
                        'json' => $json,
                    ],
                );
                $generatedCount++;
            }
        }

        foreach ($seededScripts as $script) {
            if ($script->versions()->doesntExist()) {
                $script->versions()->create([
                    ...$script->only(['name', 'image', 'cover_image', 'description', 'color']),
                    'version' => 1,
                    'json' => $script->expandedJson(),
                ]);
            }
        }

        $demoStoryteller = User::query()->where('email', 'test@example.com')->first();
        if ($demoStoryteller) {
            $demoStoryteller->favoriteScripts()->syncWithoutDetaching(
                collect($seededScripts)
                    ->reject(fn (Script $script): bool => (int) $script->creator_id === (int) $demoStoryteller->id)
                    ->pluck('id')
                    ->all(),
            );
        }
    }
}
