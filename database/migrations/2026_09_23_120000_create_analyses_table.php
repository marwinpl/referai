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
        Schema::create('analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->string('path');
            $table->string('mime');
            $table->unsignedInteger('size');
            $table->string('sha256', 64);
            $table->string('verdict')->nullable();
            $table->text('reasoning')->nullable();
            $table->string('law_reference')->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('cannot_assess_reason')->nullable();
            $table->string('error_code')->nullable();
            // Nullable: not populated by the Phase 1 upload flow — the
            // Phase 3 job records which model/prompt version actually
            // produced the verdict once it runs.
            $table->string('model')->nullable();
            $table->string('prompt_version')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'sha256']);
            $table->index(['status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analyses');
    }
};
