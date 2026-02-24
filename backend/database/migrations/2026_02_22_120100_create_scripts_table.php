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
        Schema::create('scripts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->string('color', 32)->nullable();
            $table->json('json');
            $table->timestamps();

            $table->index('name');
        });

        DB::table('scripts')->insert([
            [
                'name' => 'Назревающая беда',
                'image' => '/images/scripts/trouble-brewing.webp',
                'description' => 'Некоторые персонажи пассивно получают информацию, другим необходимо предпринять действия, чтобы узнать, кто есть кто, а третьи просто хотят спровоцировать демона на нападение. И добро, и зло могут одержать верх, совершая своевременные жертвы. «Назревающая беда» — относительно простая охота на демона, но у зла есть ряд коварных уловок с дезинформацией, поэтому игрокам за добро лучше усомниться в том, что они, как им кажется, знают, если они хотят выжить.',
                'color' => '#ab0d27',
                'json' => $this->loadScriptJson('trouble-brewing'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Восход кровавой луны',
                'image' => '/images/scripts/bad-moon-rising.webp',
                'description' => 'Демоны убивают несколько раз за ночь, и приспешники тоже принимают в этом участие. Опытные игроки могут идти на большой риск, чтобы получить достоверную информацию, но при этом могут случайно убить своих друзей. К счастью, есть много способов сохранить игрокам жизнь надолго после истечения срока их годности. Однако если хорошая команда не может определить, какие приспешники и демон участвуют в игре, их гибель практически неизбежна.',
                'color' => '#ec9834',
                'json' => $this->loadScriptJson('bad-moon-rising'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Секты и Фиалки',
                'image' => '/images/scripts/sects-and-violets.webp',
                'description' => 'Положительные персонажи каждую ночь получают невероятную информацию. Однако команда злодеев чрезвычайно разнообразна и опасна, и может внести огромную путаницу. Персонажи меняют свою мировоззрение. Игроки меняют роли. Даже команда злодеев может потерять нить повествования. Это также первое появление безумия, которое вносит всевозможные коррективы в ход событий.',
                'color' => '#8d57aa',
                'json' => $this->loadScriptJson('sects-and-violets'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scripts');
    }

    /**
     * Load script payload from backend resources.
     */
    private function loadScriptJson(string $slug): string
    {
        $path = base_path("resources/scripts/{$slug}.json");

        if (!is_file($path)) {
            return '[]';
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            return '[]';
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return '[]';
        }

        $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '[]' : $json;
    }
};
