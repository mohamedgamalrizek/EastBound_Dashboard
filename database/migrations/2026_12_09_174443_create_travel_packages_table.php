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
        Schema::create('travel_packages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('language');
            $table->string('destination');
            $table->unsignedInteger('days');
            $table->unsignedInteger('nights');
            $table->unsignedBigInteger('adult_cents');
            $table->unsignedBigInteger('child_cents');
            $table->unsignedBigInteger('adult_cost_cents');
            $table->unsignedBigInteger('child_cost_cents');
            $table->text('highlights')->nullable();
            $table->text('program');
            $table->text('included')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('travel_packages');
    }
};
