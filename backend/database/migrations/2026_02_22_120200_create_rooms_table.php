<?php

use App\Models\Room;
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
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('identifier');
            $table->string('type')->default(Room::TYPE_PRIVATE);
            $table->string('status')->default(Room::STATUS_WAIT_START);
            $table->uuid('game_uuid')->nullable();
            $table->json('table_state')->nullable();
            $table->json('nomination_state')->nullable();
            $table->unsignedInteger('timer_duration_seconds')->nullable();
            $table->timestamp('timer_started_at')->nullable();
            $table->timestamp('timer_ends_at')->nullable();
            $table->timestamp('timer_paused_at')->nullable();
            $table->unsignedInteger('timer_remaining_seconds')->nullable();
            $table->boolean('timer_pause_on_nominations')->default(false);
            $table->foreignId('script_id')->nullable()->constrained('scripts')->nullOnDelete();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('identifier', 'rooms_identifier_index');
            $table->index('type');
            $table->index('status');
            $table->index('game_uuid');
            $table->index('closed_at', 'rooms_closed_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
