<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $newTable) {
            $newTable->id();
            // No foreign key on purpose: see the Review model.
            $newTable->unsignedBigInteger('customer_id')->index();
            $newTable->foreignId('product_id')->constrained()->cascadeOnDelete();
            $newTable->unsignedTinyInteger('rating');
            $newTable->text('comment')->nullable();
            $newTable->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
