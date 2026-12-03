<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->enum('type', ['single', 'multiple', 'scale', 'text']);
            $table->string('text', 255);
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('position');
            $table->unsignedTinyInteger('min_choices')->nullable();
            $table->unsignedTinyInteger('max_choices')->nullable();
            $table->unsignedTinyInteger('scale_max')->nullable();
            $table->timestamps();

            $table->index(['poll_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
