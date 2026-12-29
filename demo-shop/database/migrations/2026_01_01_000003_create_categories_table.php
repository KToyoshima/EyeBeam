<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $newTable) {
            $newTable->id();
            $newTable->foreignId('parent_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $newTable->string('name');
            $newTable->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
