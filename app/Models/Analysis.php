<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'match_folder_id', 'status', 'path', 'mime', 'size', 'sha256'])]
class Analysis extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANNOT_ASSESS = 'cannot_assess';

    public const ERROR_INTERRUPTED = 'interrupted';

    public const ERROR_RATE_LIMITED = 'rate_limited';

    public const ERROR_DAILY_CAP_EXCEEDED = 'daily_cap_exceeded';

    public const ERROR_GEMINI_UNAVAILABLE = 'gemini_unavailable';

    public const ERROR_GEMINI_INVALID_RESPONSE = 'gemini_invalid_response';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confidence' => 'decimal:3',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchFolder(): BelongsTo
    {
        return $this->belongsTo(MatchFolder::class);
    }

    /**
     * The single source of truth for "this analysis belongs to this user" —
     * used by any query that needs to scope a list to one user's own rows
     * (e.g. AnalysisController::index()). Expresses the same rule as
     * AnalysisPolicy::view(), which gates single-model routes instead; keep
     * the two in sync if that rule ever grows a second clause.
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /**
     * Only these error codes unblock a retry (Phase 3): the analysis was
     * interrupted mid-flight, or blocked by a rate/daily cap — never a
     * genuine model failure such as an invalid response.
     */
    public function isRetryable(): bool
    {
        return $this->status === self::STATUS_FAILED && in_array($this->error_code, [
            self::ERROR_INTERRUPTED,
            self::ERROR_RATE_LIMITED,
            self::ERROR_DAILY_CAP_EXCEEDED,
        ], true);
    }
}
