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
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            $table->string('language')->default('English');
            $table->string('source')->nullable();
            $table->string('destination');
            $table->date('arrival');
            $table->date('departure');
            $table->unsignedInteger('adults')->default(1);
            $table->unsignedInteger('children')->default(0);
            $table->string('stage')->default('new')->index();
            $table->unsignedBigInteger('price_cents')->default(0);
            $table->json('program')->nullable();
            $table->json('payments')->nullable();
            $table->json('history')->nullable();
            $table->text('notes')->nullable();
            $table->text('manager_note')->nullable();
            $table->string('order_code')->nullable()->unique();
            $table->string('customer_code')->nullable()->unique();
            $table->string('invoice_code')->nullable()->unique();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
