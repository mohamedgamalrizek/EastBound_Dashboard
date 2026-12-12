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
        Schema::create('partner_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('travel_package_id')->constrained()->restrictOnDelete();
            $table->json('snapshot');
            $table->date('check_in');
            $table->unsignedInteger('adults');
            $table->unsignedInteger('children');
            $table->string('nationality');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('total_cents');
            $table->unsignedBigInteger('cost_cents');
            $table->string('status')->default('Pending');
            $table->date('pay_due')->nullable();
            $table->string('invoice_code')->nullable()->unique();
            $table->text('reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('history')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partner_bookings');
    }
};
