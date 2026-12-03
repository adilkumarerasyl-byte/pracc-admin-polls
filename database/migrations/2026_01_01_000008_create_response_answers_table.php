<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('response_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_response_id')->constrained('poll_responses')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->string('question_text_snapshot', 255);
            $table->enum('question_type_snapshot', ['single', 'multiple', 'scale', 'text']);
            $table->json('displayed_options_snapshot')->nullable();
            $table->unsignedTinyInteger('scale_value')->nullable();
            $table->string('text_value', 500)->nullable();
            $table->timestamps();

            $table->index(['poll_response_id', 'question_id']);
            $table->index(['question_id', 'scale_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_answers');
    }
};
