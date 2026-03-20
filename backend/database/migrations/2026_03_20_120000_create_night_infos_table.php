<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('night_infos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('seat_id')->nullable();
            $table->string('status');
            $table->uuid('game_uuid');
            $table->json('messages');
            $table->timestamps();

            $table->index(['room_id', 'game_uuid', 'created_at'], 'night_infos_room_game_created_idx');
            $table->index(['room_id', 'status', 'created_at'], 'night_infos_room_status_created_idx');
            $table->index('sender_id');
            $table->index('recipient_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('night_infos');
    }
};
