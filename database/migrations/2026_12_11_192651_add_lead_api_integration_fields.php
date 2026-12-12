<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table): void {
            $table->text('lead_api_key')->nullable();
            $table->string('lead_api_key_hash', 64)->nullable();
            $table->unsignedInteger('lead_api_key_version')->default(0);
            $table->timestamp('lead_api_rotated_at')->nullable();
        });
        Schema::table('trips', function (Blueprint $table): void {
            $table->string('budget_label', 100)->nullable();
            $table->dateTime('source_created_at')->nullable();
            $table->string('api_request_key', 64)->nullable()->unique();
            $table->string('api_request_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropUnique(['api_request_key']);
            $table->dropColumn(['budget_label', 'source_created_at', 'api_request_key', 'api_request_hash']);
        });
        Schema::table('system_settings', function (Blueprint $table): void {
            $table->dropColumn(['lead_api_key', 'lead_api_key_hash', 'lead_api_key_version', 'lead_api_rotated_at']);
        });
    }
};
