<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_contents', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24);
            $table->string('slug', 120);
            $table->string('scope', 120)->default('');
            $table->string('title');
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();
            $table->string('image', 2048)->nullable();
            $table->string('category', 100)->nullable();
            $table->string('destination_slug', 120)->nullable();
            $table->string('city_slug', 120)->nullable();
            $table->string('tour_type', 16)->nullable();
            $table->unsignedSmallInteger('duration')->nullable();
            $table->boolean('featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('travel_package_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['kind', 'scope', 'slug']);
            $table->index(['kind', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_contents');
    }
};
