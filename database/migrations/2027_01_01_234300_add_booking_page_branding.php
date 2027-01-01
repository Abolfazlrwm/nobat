<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('brand_color', 16)->default('teal');
        });
        Schema::table('business_photos', function (Blueprint $table) {
            $table->boolean('is_logo')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('business_photos', function (Blueprint $table) {
            $table->dropColumn('is_logo');
        });
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('brand_color');
        });
    }
};
