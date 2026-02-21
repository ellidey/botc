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
            $table->dropUnique('rooms_identifier_unique');
            $table->index('identifier', 'rooms_identifier_index');
            $table->timestamp('closed_at')->nullable()->after('deleted_at');
            $table->index('closed_at', 'rooms_closed_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropIndex('rooms_closed_at_index');
            $table->dropColumn('closed_at');
            $table->dropIndex('rooms_identifier_index');
            $table->unique('identifier', 'rooms_identifier_unique');
        });
    }
};

