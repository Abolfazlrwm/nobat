<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            // Customer history is looked up per business + phone: the
            // dashboard customer profiles aggregate on it and OTP login
            // adopts guest bookings with it. Without the composite index
            // both scan every appointment of the tenant.
            $table->index(['business_id', 'customer_phone']);
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex(['business_id', 'customer_phone']);
        });
    }
};
