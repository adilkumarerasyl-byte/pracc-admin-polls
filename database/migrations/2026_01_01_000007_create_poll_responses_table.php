<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poll_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->restrictOnDelete();
            $table->foreignId('short_link_id')->constrained('short_links')->restrictOnDelete();
            $table->string('ip_address', 45);
            $table->string('user_agent', 512);
            $table->unsignedInteger('duration_seconds');
            $table->boolean('is_suspicious')->default(false);
            $table->boolean('is_excluded')->default(false);
            $table->timestamps();

            $table->index(['poll_id', 'is_excluded', 'created_at']);
            $table->index(['poll_id', 'short_link_id', 'is_excluded', 'created_at'], 'pr_poll_link_excl_created_idx');
            $table->index(['poll_id', 'is_suspicious', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_responses');
    }
};
