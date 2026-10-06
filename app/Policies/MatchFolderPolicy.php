<?php

namespace App\Policies;

use App\Models\MatchFolder;
use App\Models\User;

/**
 * The single source of truth for "this folder belongs to this user" —
 * mirrors AnalysisPolicy's role and its 404-not-403 rationale exactly:
 * MatchFolderController consults this via Gate::forUser(...)->allows(...)
 * in update()/destroy(), then wraps the result in its own
 * abort_unless(..., 404) rather than calling authorize() — Laravel's
 * default AuthorizationException maps to 403, and the product decision is
 * that a stranger's folder 404s instead, so as not to reveal it exists
 * (E15).
 */
class MatchFolderPolicy
{
    public function update(User $user, MatchFolder $matchFolder): bool
    {
        return $user->id === $matchFolder->user_id;
    }

    public function delete(User $user, MatchFolder $matchFolder): bool
    {
        return $user->id === $matchFolder->user_id;
    }
}
