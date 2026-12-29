<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_product', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->foreignId('order_id')->constrained()->cascadeOnDelete();
            $newTable->foreignId('product_id')->constrained();
            $newTable->unsignedInteger('quantity')->default(1);
            $newTable->unique(['order_id', 'product_id']);
            $newTable->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_product');
    }
};
