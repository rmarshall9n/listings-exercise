<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('property_type')->nullable();
            $table->string('region')->nullable();
            $table->unsignedTinyInteger('min_beds')->nullable();
            $table->unsignedInteger('max_price')->nullable();
            $table->string('criteria_hash', 64);
            $table->timestamps();

            $table->unique(['user_id', 'criteria_hash']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
    }
};
