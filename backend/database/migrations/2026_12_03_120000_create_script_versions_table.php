<?php

use App\Models\Script;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('script_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('change_note')->nullable();
            $table->string('name');
            $table->string('image')->nullable();
            $table->string('cover_image')->nullable();
            $table->text('description')->nullable();
            $table->string('color', 32)->nullable();
            $table->json('json');
            $table->timestamps();
            $table->unique(['script_id', 'version']);
        });

        Schema::table('rooms', function (Blueprint $table): void {
            $table->foreignId('script_version_id')->nullable()->after('script_id')
                ->constrained('script_versions')->nullOnDelete();
        });

        Script::query()->whereNotNull('creator_id')->orderBy('id')->each(function (Script $script): void {
            $version = $script->versions()->create([
                'version' => 1,
                'name' => $script->name,
                'image' => $script->image,
                'cover_image' => $script->cover_image,
                'description' => $script->description,
                'color' => $script->color,
                'json' => $script->expandedJson(),
            ]);
            \Illuminate\Support\Facades\DB::table('rooms')->where('script_id', $script->id)
                ->update(['script_version_id' => $version->id]);
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('script_version_id');
        });
        Schema::dropIfExists('script_versions');
    }
};
