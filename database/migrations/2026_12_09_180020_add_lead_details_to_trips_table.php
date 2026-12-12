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
        Schema::table('trips', function (Blueprint $table) {
            $table->string('country')->nullable();
            $table->string('website')->nullable();
            $table->unsignedBigInteger('budget_cents')->default(0);
            $table->string('hotel_level')->default('5 Stars Luxury');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['country', 'website', 'budget_cents', 'hotel_level']);
        });
    }
};
