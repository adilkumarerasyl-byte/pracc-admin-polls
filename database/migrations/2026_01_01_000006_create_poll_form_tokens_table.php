<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poll_form_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('short_link_id')->constrained('short_links')->cascadeOnDelete();
            $table->char('token', 64)->unique();
            $table->char('visitor_key', 64);
            $table->json('options_order')->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['short_link_id', 'visitor_key', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_form_tokens');
    }
};
