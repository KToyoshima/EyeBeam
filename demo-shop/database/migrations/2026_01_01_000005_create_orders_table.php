<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $newTable->string('status')->default('pending');
            $newTable->timestamp('placed_at')->nullable();
            $newTable->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
