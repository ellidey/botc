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
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->uuid('game_uuid')->nullable();
            $table->text('text');
            $table->timestamps();

            $table->index('room_id');
            $table->index('sender_id');
            $table->index('recipient_id');
            $table->index(['room_id', 'recipient_id', 'created_at'], 'messages_room_recipient_created_at_idx');
            $table->index(['room_id', 'game_uuid', 'recipient_id', 'created_at'], 'messages_room_game_recipient_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
