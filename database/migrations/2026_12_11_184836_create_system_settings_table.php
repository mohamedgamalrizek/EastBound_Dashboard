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
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->json('values');
            $table->string('logo_path')->nullable();
            $table->string('favicon_path')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::table('system_settings')->insert(['id' => 1, 'values' => '{}', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $role = DB::table('access_roles')->where('key', 'gm')->first();
        if ($role) {
            $permissions = json_decode($role->permissions, true);
            $permissions[] = 'manageSettings';
            DB::table('access_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique($permissions)))]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (DB::table('access_roles')->get() as $role) {
            $permissions = array_values(array_diff(json_decode($role->permissions, true), ['manageSettings']));
            DB::table('access_roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
        Schema::dropIfExists('system_settings');
    }
};
