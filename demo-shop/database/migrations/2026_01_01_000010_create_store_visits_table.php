<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_visits', function (Blueprint $newTable) {
            $newTable->id();
            // No model on purpose, so that a scan has a table like this to report.
            $newTable->string('page');
            $newTable->timestamp('visited_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_visits');
    }
};
