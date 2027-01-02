<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->unsignedTinyInteger('commission_percent')->nullable();
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedTinyInteger('commission_percent')->nullable();
            $table->unsignedInteger('commission_price')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('commission_percent');
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['commission_percent', 'commission_price']);
        });
    }
};
