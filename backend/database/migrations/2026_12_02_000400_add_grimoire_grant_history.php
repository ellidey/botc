<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('room_grimoire_access', 'was_granted')) {
            Schema::table('room_grimoire_access', function (Blueprint $table) {
                $table->boolean('was_granted')->default(false);
            });
        }
        DB::table('room_grimoire_access')->where('status', 'accepted')->update(['was_granted' => true]);
    }

    public function down(): void
    {
        Schema::table('room_grimoire_access', function (Blueprint $table) {
            $table->dropColumn('was_granted');
        });
    }
};
