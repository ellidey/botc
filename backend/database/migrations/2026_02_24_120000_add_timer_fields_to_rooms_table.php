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
        Schema::table('rooms', function (Blueprint $table): void {
            $table->unsignedInteger('timer_duration_seconds')->nullable()->after('status');
            $table->timestamp('timer_started_at')->nullable()->after('timer_duration_seconds');
            $table->timestamp('timer_ends_at')->nullable()->after('timer_started_at');
            $table->timestamp('timer_paused_at')->nullable()->after('timer_ends_at');
            $table->unsignedInteger('timer_remaining_seconds')->nullable()->after('timer_paused_at');
            $table->boolean('timer_pause_on_nominations')->default(false)->after('timer_remaining_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn([
                'timer_duration_seconds',
                'timer_started_at',
                'timer_ends_at',
                'timer_paused_at',
                'timer_remaining_seconds',
                'timer_pause_on_nominations',
            ]);
        });
    }
};
