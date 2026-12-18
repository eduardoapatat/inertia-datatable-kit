<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->foreignId('parent_id')->nullable();
            $table->boolean('active')->default(true);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('category_id')->nullable();
            $table->string('sku')->nullable();
            $table->unsignedInteger('price')->nullable();
            $table->unsignedInteger('stock');
            $table->boolean('featured')->nullable();
            $table->decimal('rating', 3, 1)->nullable();
            $table->string('status')->nullable();
            $table->unsignedTinyInteger('priority')->nullable();
            $table->string('shelf')->nullable();
            $table->date('released_on')->nullable();
            $table->dateTime('published_at')->nullable();
            // Internal value that no table declares: it must never reach the response.
            $table->unsignedInteger('cost');
            $table->timestamps();
        });

        // Same column name as categories: a hasOneThrough query must qualify it.
        Schema::create('managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id');
            $table->string('name')->nullable();
        });

        Schema::create('product_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->unsignedInteger('weight')->nullable();
            $table->boolean('fragile')->nullable();
            $table->string('finish')->nullable();
            $table->date('expires_on')->nullable();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('active')->default(true);
        });

        // No unique key on purpose: a product may get the same tag twice.
        Schema::create('product_tag', function (Blueprint $table) {
            $table->foreignId('product_id');
            $table->foreignId('tag_id');
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->string('author')->nullable();
            $table->decimal('rating', 3, 1)->nullable();
            $table->date('created_on')->nullable();
        });

        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->morphs('imageable');
            $table->string('path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('product_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('product_details');
        Schema::dropIfExists('managers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
