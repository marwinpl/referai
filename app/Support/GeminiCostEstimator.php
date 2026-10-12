<?php

namespace App\Support;

/**
 * Turns summed prompt/completion token counts into an estimated USD cost,
 * using the per-1M-token prices in config('services.gemini'). Both prices
 * default to 0 (see services.php), so an unconfigured install reports
 * $0.00 rather than a fabricated number.
 */
class GeminiCostEstimator
{
    public function estimateUsd(int $promptTokens, int $completionTokens): float
    {
        $inputPrice = (float) config('services.gemini.price_per_million_input_tokens', 0);
        $outputPrice = (float) config('services.gemini.price_per_million_output_tokens', 0);

        return ($promptTokens / 1_000_000 * $inputPrice)
            + ($completionTokens / 1_000_000 * $outputPrice);
    }
}
