<?php

namespace App\Services\Gemini;

use RuntimeException;

/**
 * Base type for GeminiClient failures, so callers can catch every Gemini
 * failure mode with one type when they don't need to distinguish the cause.
 */
class GeminiException extends RuntimeException {}
