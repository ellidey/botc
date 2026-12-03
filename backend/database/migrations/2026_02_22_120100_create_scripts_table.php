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
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('image')->nullable();
            $table->string('cover_image')->nullable();
            $table->text('description')->nullable();
            $table->string('color', 32)->nullable();
            $table->json('json');
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('script_favorites', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'script_id']);
        });

        Schema::create('script_likes', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'script_id']);
        });

        Schema::create('script_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['script_id', 'created_at']);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('team', 20);
            $table->string('edition', 20);
            $table->string('alignment', 20);
            $table->text('description');
            $table->string('image', 255);
            $table->string('image_good', 255)->nullable();
            $table->string('image_evil', 255)->nullable();
            $table->decimal('first_night', 8, 3)->nullable();
            $table->text('first_night_reminder')->nullable();
            $table->decimal('other_night', 8, 3)->nullable();
            $table->text('other_night_reminder')->nullable();
            $table->json('reminders')->nullable();
            $table->json('reminders_global')->nullable();
            $table->boolean('setup')->default(false);
            $table->json('special')->nullable();
            $table->timestamps();

            $table->index(['team', 'edition']);
            $table->index('alignment');
        });

        DB::table('roles')->insert($this->defaultRoles());

        DB::table('scripts')->insert([
            [
                'name' => 'Назревающая беда',
                'image' => '/images/scripts/trouble-brewing.png',
                'cover_image' => '/images/scripts/trouble-brewing-header.png',
                'description' => 'Некоторые персонажи пассивно получают информацию, другим необходимо предпринять действия, чтобы узнать, кто есть кто, а третьи просто хотят спровоцировать демона на нападение. И добро, и зло могут одержать верх, совершая своевременные жертвы. «Назревающая беда» — относительно простая охота на демона, но у зла есть ряд коварных уловок с дезинформацией, поэтому игрокам за добро лучше усомниться в том, что они, как им кажется, знают, если они хотят выжить.',
                'color' => '#ab0d27',
                'json' => $this->loadCompactScriptJson('trouble-brewing'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Восход кровавой луны',
                'image' => '/images/scripts/bad-moon-rising.png',
                'cover_image' => '/images/scripts/bad-moon-rising-header.png',
                'description' => 'Демоны убивают несколько раз за ночь, и приспешники тоже принимают в этом участие. Опытные игроки могут идти на большой риск, чтобы получить достоверную информацию, но при этом могут случайно убить своих друзей. К счастью, есть много способов сохранить игрокам жизнь надолго после истечения срока их годности. Однако если хорошая команда не может определить, какие приспешники и демон участвуют в игре, их гибель практически неизбежна.',
                'color' => '#ec9834',
                'json' => $this->loadCompactScriptJson('bad-moon-rising'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Секты и Фиалки',
                'image' => '/images/scripts/sects-and-violets.png',
                'cover_image' => '/images/scripts/sects-and-violets-header.png',
                'description' => 'Положительные персонажи каждую ночь получают невероятную информацию. Однако команда злодеев чрезвычайно разнообразна и опасна, и может внести огромную путаницу. Персонажи меняют свою мировоззрение. Игроки меняют роли. Даже команда злодеев может потерять нить повествования. Это также первое появление безумия, которое вносит всевозможные коррективы в ход событий.',
                'color' => '#8d57aa',
                'json' => $this->loadCompactScriptJson('sects-and-violets'),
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
        Schema::dropIfExists('script_favorites');
        Schema::dropIfExists('script_comments');
        Schema::dropIfExists('script_likes');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('scripts');
    }

    /**
     * Load localized base roles and their locally hosted token images.
     *
     * @return array<int, array<string, mixed>>
     */
    private function defaultRoles(): array
    {
        $path = base_path('resources/roles/core-roles.json');
        if (! is_file($path)) {
            return [];
        }

        $raw = file_get_contents($path);
        $roles = $raw === false ? null : json_decode($raw, true);
        if (! is_array($roles)) {
            return [];
        }

        $now = now();

        return array_map(static fn (array $role): array => [
            'code' => $role['code'],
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
            'reminders' => isset($role['reminders'])
                ? json_encode($role['reminders'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'reminders_global' => isset($role['reminders_global'])
                ? json_encode($role['reminders_global'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'setup' => (bool) ($role['setup'] ?? false),
            'special' => isset($role['special'])
                ? json_encode($role['special'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $roles);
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

    private function loadCompactScriptJson(string $slug): string
    {
        $decoded = json_decode($this->loadScriptJson($slug), true);
        if (! is_array($decoded) || ! isset($decoded[0]) || ! is_array($decoded[0])) {
            return '[]';
        }

        $compact = [$decoded[0]];

        foreach (array_slice($decoded, 1) as $role) {
            if (! is_array($role)) {
                continue;
            }

            $code = DB::table('roles')
                ->where('name', (string) ($role['name'] ?? ''))
                ->where('team', (string) ($role['team'] ?? ''))
                ->value('code');

            if (! is_string($code) || $code === '') {
                throw new RuntimeException('Не удалось сопоставить роль базового сценария: '.($role['name'] ?? 'без имени'));
            }

            $compact[] = $code;
        }

        $json = json_encode($compact, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '[]' : $json;
    }
};
