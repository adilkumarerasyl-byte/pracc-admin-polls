<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->restrictOnDelete();
            $table->string('code', 16)->unique();
            $table->string('name', 64);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('max_responses')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('clicks_count')->default(0);
            $table->unsignedInteger('responses_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['poll_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('short_links');
    }
};
