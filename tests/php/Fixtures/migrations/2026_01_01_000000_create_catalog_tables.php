<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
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
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
