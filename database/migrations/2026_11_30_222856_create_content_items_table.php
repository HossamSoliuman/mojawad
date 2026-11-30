<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('stage')->default('make');
            $table->morphs('subject');
            $table->foreignId('tilawa_id')->nullable()->constrained('tilawat')->nullOnDelete();
            $table->foreignId('qari_id')->nullable()->constrained('qaris')->nullOnDelete();
            $table->string('title')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id']);
            $table->index(['type', 'stage']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('content_items');
    }
};
