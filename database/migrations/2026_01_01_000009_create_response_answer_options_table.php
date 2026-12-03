<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('response_answer_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('response_answer_id')->constrained('response_answers')->cascadeOnDelete();
            $table->foreignId('question_option_id')->constrained('question_options')->restrictOnDelete();
            $table->string('option_text_snapshot', 128);

            $table->unique(['response_answer_id', 'question_option_id'], 'rao_answer_option_unique');
            $table->index(['question_option_id', 'response_answer_id'], 'rao_option_answer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_answer_options');
    }
};
