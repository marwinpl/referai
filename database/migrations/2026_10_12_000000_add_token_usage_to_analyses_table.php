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
        Schema::table('analyses', function (Blueprint $table) {
            // Nullable, same reasoning as `model`/`prompt_version`/`latency_ms`
            // above them: only the Phase 3+ job ever populates these, and
            // only on a run that actually got a Gemini response (never on a
            // request-level failure such as rate_limited/gemini_unavailable).
            // Feeds the dashboard's token-cost estimate (DashboardController).
            $table->unsignedInteger('prompt_tokens')->nullable()->after('latency_ms');
            $table->unsignedInteger('completion_tokens')->nullable()->after('prompt_tokens');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('analyses', function (Blueprint $table) {
            $table->dropColumn(['prompt_tokens', 'completion_tokens']);
        });
    }
};
