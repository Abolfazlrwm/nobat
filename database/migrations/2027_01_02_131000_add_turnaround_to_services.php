<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('turnaround_minutes')->default(0);
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->dateTime('reserved_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('turnaround_minutes');
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('reserved_until');
        });
    }
};
