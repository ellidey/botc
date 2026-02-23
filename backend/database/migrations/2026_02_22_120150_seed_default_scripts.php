<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('scripts')) {
            return;
        }

        $this->upsertScript(
            name: 'Trouble Brewing',
            image: '/images/scripts/trouble-brewing.webp',
            slug: 'trouble-brewing',
        );

        $this->upsertScript(
            name: 'Bad Moon Rising',
            image: '/images/scripts/bad-moon-rising.webp',
            slug: 'bad-moon-rising',
        );

        $this->upsertScript(
            name: 'Sects&Violets',
            image: null,
            slug: 'sects-and-violets',
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('scripts')) {
            return;
        }

        DB::table('scripts')
            ->whereIn('name', ['Trouble Brewing', 'Bad Moon Rising', 'Sects&Violets'])
            ->delete();
    }

    /**
     * Insert or update script row.
     */
    private function upsertScript(string $name, ?string $image, string $slug): void
    {
        DB::table('scripts')->updateOrInsert(
            ['name' => $name],
            [
                'image' => $image,
                'json' => $this->loadScriptJson($slug),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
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
