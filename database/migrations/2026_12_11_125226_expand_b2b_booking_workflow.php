<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('travel_package_id')->nullable()->change();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sales_approved_at')->nullable();
            $table->string('sales_approved_by')->nullable();
            $table->timestamp('reservation_at')->nullable();
            $table->string('reservation_by')->nullable();
            $table->text('reservation_note')->nullable();
            $table->json('payments')->nullable();
            $table->json('travelers')->nullable();
            $table->json('tailor_made')->nullable();
            $table->json('price_lines')->nullable();
            $table->unsignedInteger('singles')->default(0);
        });
        Schema::table('travel_packages', function (Blueprint $table): void {
            $table->json('rates')->nullable();
            $table->json('supplements')->nullable();
            $table->unsignedTinyInteger('free_under')->default(2);
            $table->unsignedTinyInteger('child_max')->default(11);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->string('payment_terms')->default('Cash');
            $table->unsignedBigInteger('credit_limit_cents')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('partner_bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn(['sales_approved_at', 'sales_approved_by', 'reservation_at', 'reservation_by', 'reservation_note', 'payments', 'travelers', 'tailor_made', 'price_lines', 'singles']);
        });
        Schema::table('travel_packages', function (Blueprint $table): void {
            $table->dropColumn(['rates', 'supplements', 'free_under', 'child_max']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['payment_terms', 'credit_limit_cents']);
        });
    }
};
