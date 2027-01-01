<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve the historical interpretation of every existing schedule.
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('booking_timezone', 64)->default('UTC');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('booking_timezone');
        });
    }
};
