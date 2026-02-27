<?php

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
        Schema::create('travelers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description');
            $table->string('image')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        $travelers = $this->defaultTravelers();
        if ($travelers !== []) {
            DB::table('travelers')->insert($travelers);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('travelers');
    }

    /**
     * Build default travelers list from public images.
     *
     * @return array<int, array<string, mixed>>
     */
    private function defaultTravelers(): array
    {
        $now = now();

        return [
            [
                'name' => 'Вор',
                'description' => 'Каждую ночь выбирайте игрока (не себя): его голос будет иметь отрицательный вес завтра.',
                'image' => '/images/travelers/thief.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Бюрократ',
                'description' => 'Каждый вечер выбирайте игрока (не себя): его голос засчитывается как 3 голоса завтра.',
                'image' => '/images/travelers/bureaucrat.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Бариста',
                'description' => 'Каждую ночь, до наступления сумерек, 1) игрок становится трезвым, здоровым и получает достоверную информацию, или 2) его способность срабатывает дважды. Он узнает, какой именно случай произошел.',
                'image' => '/images/travelers/barista.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Куртизанка',
                'description' => 'Каждую ночь* выбирайте одного из живых игроков: если он согласится, вы узнаете его персонажа, но вы оба можете погибнуть.',
                'image' => '/images/travelers/harlot.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Мясник',
                'description' => 'Каждый день после первой казни вы можете выдвигать кандидатуру снова.',
                'image' => '/images/travelers/butcher.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Кэклджек',
                'description' => 'Каждый день выбирайте игрока: сегодня вечером другой игрок меняет персонажа.',
                'image' => '/images/travelers/cacklejack.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Стрелок',
                'description' => 'Каждый день после подсчета первого голоса вы можете выбрать игрока, принявшего участие в голосовании: он умирает.',
                'image' => '/images/travelers/gunslinger.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Матрона',
                'description' => 'Каждый день вы можете выбрать до 3 пар по 2 игрока для обмена местами. Игрокам запрещено покидать свои места для разговоров наедине.',
                'image' => '/images/travelers/matron.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Гангстер',
                'description' => 'Один раз в день вы можете убить живого соседа, если другой живой сосед с вами согласен.',
                'image' => '/images/travelers/gangster.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Собиратель костей',
                'description' => 'Один раз за игру, ночью*, выберите погибшего игрока: он восстанавливает свои способности до наступления сумерек.',
                'image' => '/images/travelers/bonecollector.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Судья',
                'description' => 'Один раз за игру, если другой игрок номинирован, вы можете его помиловать или казнить.',
                'image' => '/images/travelers/judge.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Ученик',
                'description' => 'В первую ночь вы получаете способность Горожанина (если вы добрый) или способность Приспешника (если вы злой).',
                'image' => '/images/travelers/apprentice.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Нищий',
                'description' => 'Для голосования необходимо использовать жетон голосования. Если умерший игрок отдаст вам свой жетон, вы узнаете его мировоззрение. Вы трезвы и здоровы.',
                'image' => '/images/travelers/beggar.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Девиант',
                'description' => 'Если ты сегодня был смешным, то не умрешь в изгнании.',
                'image' => '/images/travelers/deviant.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Козел отпущения',
                'description' => 'Если игрок вашей мировоззрения будет казнен, вас могут казнить вместо него.',
                'image' => '/images/travelers/scapegoat.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Гном',
                'description' => 'Все игроки в начале игры знают игрока вашей мировоззрения. Вы можете убить любого, кто выдвинет его кандидатуру.',
                'image' => '/images/travelers/gnome.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Епископ',
                'description' => 'Только Рассказчик может выдвигать кандидатуры. Каждый день необходимо выдвинуть как минимум одного игрока из противоположной команды.',
                'image' => '/images/travelers/bishop.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Вудон',
                'description' => 'Только вы и мертвые можете голосовать. Им не нужен жетон для голосования. 50%-ное большинство не требуется.',
                'image' => '/images/travelers/voudon.webp',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];
    }
};
