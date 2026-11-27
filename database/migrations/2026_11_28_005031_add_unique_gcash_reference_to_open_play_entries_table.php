<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * One GCash receipt can only pay for one open play sign-up, same as bookings.
     */
    public function up(): void
    {
        Schema::table('open_play_entries', function (Blueprint $table) {
            $table->unique('gcash_reference');
        });
    }

    public function down(): void
    {
        Schema::table('open_play_entries', function (Blueprint $table) {
            $table->dropUnique(['gcash_reference']);
        });
    }
};
