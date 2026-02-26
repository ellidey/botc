<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->json('marked_seat_ids')->nullable()->after('marked_seat_id');
        });

        DB::table('rooms')
            ->whereNotNull('marked_seat_id')
            ->orderBy('id')
            ->chunkById(100, function ($rooms): void {
                foreach ($rooms as $room) {
                    $seatId = is_numeric($room->marked_seat_id) ? (int) $room->marked_seat_id : null;
                    DB::table('rooms')
                        ->where('id', $room->id)
                        ->update([
                            'marked_seat_ids' => $seatId !== null && $seatId > 0 ? json_encode([$seatId]) : json_encode([]),
                        ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn('marked_seat_ids');
        });
    }
};

