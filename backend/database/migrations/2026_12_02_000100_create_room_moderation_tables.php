<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_table_bans', function (Blueprint $table): void {
            $table->foreignId('storyteller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['storyteller_id', 'blocked_user_id']);
        });

        Schema::create('room_storyteller_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inviter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invitee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->unique(['room_id', 'invitee_id']);
        });

        Schema::create('room_storyteller_states', function (Blueprint $table): void {
            $table->foreignId('room_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('bluff_role_ids')->nullable();
            $table->boolean('grimoire_open')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_storyteller_states');
        Schema::dropIfExists('room_storyteller_invitations');
        Schema::dropIfExists('user_table_bans');
    }
};
