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

    public const CANNOT_ASSESS_UNCLEAR = 'unclear';

    public const CANNOT_ASSESS_OUT_OF_SCOPE = 'out_of_scope';

    public const CANNOT_ASSESS_NO_CONTACT_VISIBLE = 'no_contact_visible';

    /**
     * @var array<int, string>
     */
    public const CANNOT_ASSESS_REASONS = [
        self::CANNOT_ASSESS_TOO_LONG,
        self::CANNOT_ASSESS_UNCLEAR,
        self::CANNOT_ASSESS_OUT_OF_SCOPE,
        self::CANNOT_ASSESS_NO_CONTACT_VISIBLE,
    ];

    public function __construct(
        public string $status,
        public string $reasoning,
        public ?string $lawReference,
        public ?float $confidence,
        public ?string $cannotAssessReason,
    ) {}
}
