<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('player_game_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('game_uuid');
            $table->foreignId('script_id')->nullable()->constrained()->nullOnDelete();
            $table->string('script_name')->nullable();
            $table->string('role_name')->nullable();
            $table->boolean('hosted')->default(false);
            $table->string('winner', 4)->nullable();
            $table->boolean('won')->nullable();
            $table->timestamp('finished_at');
            $table->unique(['user_id', 'game_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_game_results');
    }
};
