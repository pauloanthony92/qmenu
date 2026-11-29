<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurants', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('template')->default('moderno');
            $table->string('service_mode')->default('mesa');
            $table->string('brand_primary', 7)->default('#173F35');
            $table->string('brand_accent', 7)->default('#D97736');
            $table->json('tagline')->nullable();
            $table->string('cover_path')->nullable();
            $table->unsignedInteger('cover_width')->nullable();
            $table->unsignedInteger('cover_height')->nullable();
            $table->string('logo_path')->nullable();
            $table->unsignedInteger('logo_width')->nullable();
            $table->unsignedInteger('logo_height')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('instagram')->nullable();
            $table->string('facebook')->nullable();
            $table->json('locales');
            $table->string('default_locale', 5)->default('pt');
            $table->string('timezone')->default('Europe/Lisbon');
            $table->boolean('ordering_enabled')->default(true);
            $table->json('payment_methods');
            $table->json('tip_percentages');
            $table->boolean('split_equal')->default(true);
            $table->boolean('split_items')->default(true);
            $table->unsignedInteger('menu_version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('host')->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0 = domingo
            $table->time('opens');
            $table->time('closes'); // se for menor que opens, fecha no dia seguinte
            $table->index(['restaurant_id', 'weekday']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('slug');
            $table->json('name');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->unique(['restaurant_id', 'slug']);
        });

        Schema::create('dishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedInteger('price_cents');
            $table->string('photo_path')->nullable();
            $table->unsignedInteger('photo_width')->nullable();
            $table->unsignedInteger('photo_height')->nullable();
            $table->string('tag')->nullable();
            $table->json('allergens');
            $table->boolean('sold_out')->default(false);
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dish_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->boolean('required')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->unsignedInteger('extra_cents')->default(0);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('options');
        Schema::dropIfExists('option_groups');
        Schema::dropIfExists('dishes');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('opening_hours');
        Schema::dropIfExists('domains');
        Schema::dropIfExists('restaurants');
    }
};
