<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->foreignId('category_id')->constrained();
            $newTable->string('name');
            $newTable->unsignedInteger('price_in_cents');
            $newTable->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
