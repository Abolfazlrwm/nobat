<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('customer_phone', 15);
            $table->text('body');
            $table->timestamps();
            $table->unique(['business_id', 'customer_phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notes');
    }
};
