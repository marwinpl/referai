<?php

namespace App\Services\Gemini;

/**
 * Thrown when Gemini could not be reached or refused the request for an
 * operational reason: retries exhausted (429/5xx), a network-level
 * connection failure, or an invalid API key / disabled billing (403,
 * `API_KEY_INVALID`). Phase 3 maps this to a retryable error_code.
 */
class GeminiUnavailableException extends GeminiException {}
