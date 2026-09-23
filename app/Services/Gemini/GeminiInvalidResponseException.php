<?php

namespace App\Services\Gemini;

/**
 * Thrown when Gemini's response fails schema validation, or is missing
 * `reasoning` for a foul/no_foul verdict.
 *
 * Guardrail (PRD): never return a bare verdict without reasoning — an
 * invalid or empty response always becomes `failed` (Phase 3), never a
 * verdict shown to the user.
 */
class GeminiInvalidResponseException extends GeminiException {}
