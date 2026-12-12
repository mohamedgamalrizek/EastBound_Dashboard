<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('access_roles', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name')->unique();
            $table->string('profile');
            $table->text('description')->nullable();
            $table->json('permissions');
            $table->boolean('read_only')->default(false);
            $table->boolean('system')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        foreach (config('flow.roles') as $key => $name) {
            DB::table('access_roles')->insert(['key' => $key, 'name' => $name, 'profile' => $key, 'permissions' => json_encode(config('flow.permissions.'.$key, [])), 'read_only' => $key === 'ceo', 'system' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('access_roles');
    }
};
