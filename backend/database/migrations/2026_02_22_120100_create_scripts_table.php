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
            $table->json('json');
            $table->timestamps();

            $table->index('name');
        });

        DB::table('scripts')->insert([
            [
                'name' => 'Надвигается беда',
                'image' => '/images/scripts/trouble-brewing.webp',
                'json' => $this->loadScriptJson('trouble-brewing'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Восход кровавой луны',
                'image' => '/images/scripts/bad-moon-rising.webp',
                'json' => $this->loadScriptJson('bad-moon-rising'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Секты и Фиалки',
                'image' => null,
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
