<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->string('name');
            $newTable->string('email')->unique();
            $newTable->timestamps();
            $newTable->softDeletes();
        });

        Schema::create('books', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->foreignId('author_id')->constrained();
            $newTable->string('title');
            $newTable->string('condition');
            $newTable->json('keywords');
            $newTable->decimal('price');
            $newTable->date('published_on');
            $newTable->boolean('is_available');
            $newTable->timestamps();
        });

        Schema::create('shelves', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->string('label', 10);
        });

        Schema::create('book_shelf', function (Blueprint $newTable) {
            $newTable->foreignId('book_id')->constrained()->cascadeOnDelete();
            $newTable->foreignId('shelf_id')->constrained('shelves')->cascadeOnDelete();
            $newTable->unsignedInteger('position');
        });
    }
};
