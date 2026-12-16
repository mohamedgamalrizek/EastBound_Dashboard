<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->date('arrival')->nullable()->change();
            $table->date('departure')->nullable()->change();
            $table->unsignedSmallInteger('requested_duration')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('trips')->whereNull('arrival')->orWhereNull('departure')->exists()) {
            throw new RuntimeException('Complete the dates of partial leads before rolling back.');
        }

        Schema::table('trips', function (Blueprint $table): void {
            $table->date('arrival')->nullable(false)->change();
            $table->date('departure')->nullable(false)->change();
            $table->dropColumn('requested_duration');
        });
    }
};
