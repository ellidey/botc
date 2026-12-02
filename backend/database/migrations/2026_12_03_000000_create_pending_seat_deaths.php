<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pending_seat_deaths', function (Blueprint $table) {
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seat_id');
            $table->primary(['room_id', 'seat_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_seat_deaths');
    }
};
