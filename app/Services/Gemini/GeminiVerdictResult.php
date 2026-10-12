<?php

namespace App\Services\Gemini;

/**
 * Immutable result of GeminiClient::analyze(). Separates parsing of
 * Gemini's raw response from the rest of the pipeline — Phase 3 maps this
 * onto Analysis columns without needing to know the raw response shape.
 */
readonly class GeminiVerdictResult
{
    public const STATUS_FOUL = 'foul';

    public const STATUS_NO_FOUL = 'no_foul';

    public const STATUS_CANNOT_ASSESS = 'cannot_assess';

    public const CANNOT_ASSESS_TOO_LONG = 'too_long';

    /**
     * Internal fallback/system-detected value only — no longer part of the
     * model-choosable set (dropped from CANNOT_ASSESS_REASONS below). This
     * is the value GeminiClient itself assigns for a blocked/SAFETY
     * response or an unrecognized `cannot_assess_reason` string; the model
     * is never instructed or allowed to pick it directly via the schema
     * enum.
     */
    public const CANNOT_ASSESS_UNCLEAR = 'unclear';

    public const CANNOT_ASSESS_OUT_OF_SCOPE = 'out_of_scope';

    public const CANNOT_ASSESS_NO_CONTACT_VISIBLE = 'no_contact_visible';

    /**
     * The reasons the model itself may self-report via the response schema.
     * Deliberately excludes CANNOT_ASSESS_UNCLEAR, which stays defined above
     * as an internal fallback value only.
     *
     * @var array<int, string>
     */
    public const CANNOT_ASSESS_REASONS = [
        self::CANNOT_ASSESS_TOO_LONG,
        self::CANNOT_ASSESS_OUT_OF_SCOPE,
        self::CANNOT_ASSESS_NO_CONTACT_VISIBLE,
    ];

    public function __construct(
        public string $status,
        public string $reasoning,
        public ?string $lawReference,
        public ?float $confidence,
        public ?string $cannotAssessReason,
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
    ) {}
}
