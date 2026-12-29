<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->foreignId('order_id')->constrained()->cascadeOnDelete();
            $newTable->unsignedInteger('amount_in_cents');
            $newTable->timestamp('paid_at')->nullable();
            $newTable->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
