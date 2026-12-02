<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spectator_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('game_uuid')->nullable();
            $table->text('text');
            $table->timestamps();
            $table->index(['room_id', 'game_uuid', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spectator_messages');
    }
};
