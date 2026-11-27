<?php

use App\Models\Fabled;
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
        Schema::create('fabled', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->enum('type', [
                Fabled::TYPE_STORYTELLER,
                Fabled::TYPE_CHRONICLER,
            ]);
            $table->timestamps();

            $table->index('name');
            $table->index('type');
        });

        $fabledRecords = $this->defaultFabled();
        if ($fabledRecords !== []) {
            DB::table('fabled')->insert($fabledRecords);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fabled');
    }

    /**
     * Заполни здесь нужных fabled-персонажей.
     *
     * @return array<int, array<string, mixed>>
     */
    private function defaultFabled(): array
    {
        $now = now();

        return [
            [
                'name' => 'Контрабандист',
                'image' => '/images/fabled/bootlegger.webp',
                'description' => 'В этом сценарии есть авторские персонажи или правила.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Ангел',
                'image' => '/images/fabled/angel.webp',
                'description' => 'Что-то плохое может случиться с тем, кто в наибольшей степени виновен в смерти нового игрока.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Буддист',
                'image' => '/images/fabled/buddhist.webp',
                'description' => 'В течение первых 2 минут каждого дня опытные игроки не могут разговаривать.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Деус экс Фиаско',
                'image' => '/images/fabled/deusexfiasco.webp',
                'description' => 'По крайней мере, один раз за игру Рассказчик совершит ошибку, исправит её и публично признает.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Джинн',
                'image' => '/images/fabled/djinn.webp',
                'description' => 'Используйте особое правило Джинна. Все игроки знают, что это такое.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Предсказатель Судного дня',
                'image' => '/images/fabled/doomsayer.webp',
                'description' => 'Если в живых осталось 4 или более игроков, каждый выживший игрок может публично выбрать один раз за игру, что игрок его мировоззрения умрет.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Герцогиня',
                'image' => '/images/fabled/duchess.webp',
                'description' => 'Каждый день 3 игрока могут посетить вас. Ночью каждый посетитель узнает, сколько посетителей злые, но 1 получает ложную информацию.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Паромщик',
                'image' => '/images/fabled/ferryman.webp',
                'description' => 'В последний день все погибшие игроки получают обратно свой жетон голоса.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Фиббин',
                'image' => '/images/fabled/fibbin.webp',
                'description' => 'Один раз за игру 1 хороший игрок может получить неверную информацию.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Скрипач',
                'image' => '/images/fabled/fiddler.webp',
                'description' => 'Один раз за игру Демон тайно выбирает одного из противников: все игроки выбирают, кто из этих двух игроков победит.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Адский библиотекарь',
                'image' => '/images/fabled/hellslibrarian.webp',
                'description' => 'С тем, кто заговорит, когда Рассказчик попросит о тишине, может случиться что-то плохое.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Революционер',
                'image' => '/images/fabled/revolutionary.webp',
                'description' => 'Известно, что два соседних игрока имеют одинаковое мировоззрение. Один раз за игру один из них может определяться неверно.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Страж',
                'image' => '/images/fabled/sentinel.webp',
                'description' => 'В игре может быть на 1 аутсайдера больше или на 1 меньше.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Дух слоновой кости',
                'image' => '/images/fabled/spiritofivory.webp',
                'description' => 'Не может быть более 1 лишнего злого игрока.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Игрушечник',
                'image' => '/images/fabled/toymaker.webp',
                'description' => 'Демон может не атаковать и должен сделать это хотя бы один раз за игру. Злые игроки получают обычную стартовую информацию.',
                'type' => Fabled::TYPE_STORYTELLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Большой парик',
                'image' => '/images/fabled/bigwig.webp',
                'description' => 'Каждый номинант выбирает игрока: до голосования говорить может только он, и он должен злиться на номинанта, иначе он может умереть.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Садовник',
                'image' => '/images/fabled/gardener.webp',
                'description' => 'Рассказчик назначает персонажа одному или нескольким игрокам.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Бог Уг',
                'image' => '/images/fabled/godofug.webp',
                'description' => 'Одна шляпа Уг. Когда надеваешь шляпу Уг, нужно произносить по одному звуку за раз, но голосовать дважды. Если не получается, передаешь шляпу Уг.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Индуист',
                'image' => '/images/fabled/hindu.webp',
                'description' => 'Первые 4 игрока, погибшие в результате смерти, немедленно перерождаются в Путешественников того же мировоззрения.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Лжецы',
                'image' => '/images/fabled/knaves.webp',
                'description' => 'Есть два рассказчика: один лжет, а другой говорит правду. Один раз за игру, на закате, они могут поменяться местами.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Папа',
                'image' => '/images/fabled/pope.webp',
                'description' => 'В игре есть повторяющиеся хорошие персонажи. Они также могут быть блефом.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Ловец бури',
                'image' => '/images/fabled/stormcatcher.webp',
                'description' => 'Назовите доброго персонажа. Если он находится в игре, он может умереть только казнью, но злые игроки узнают, кто это.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Тор',
                'image' => '/images/fabled/tor.webp',
                'description' => 'Игроки не знают своего персонажа или его мировоззрения. Они узнают их после смерти.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Чревовещатель',
                'image' => '/images/fabled/ventriloquist.webp',
                'description' => 'Если игрок безумен как новый персонаж во время своего выдвижения, он может не умереть, если его казнят сегодня.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Зеномансер',
                'image' => '/images/fabled/zenomancer.webp',
                'description' => 'У каждого из одного или нескольких игроков есть цель. Достигнув её, игрок получает ценную информацию.',
                'type' => Fabled::TYPE_CHRONICLER,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];
    }
};
