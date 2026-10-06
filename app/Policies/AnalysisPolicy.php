<?php

namespace App\Policies;

use App\Models\Analysis;
use App\Models\User;

/**
 * The single source of truth for the ownership rule on Analysis records.
 * AnalysisController consults this via Gate::forUser(...)->allows('view', ...)
 * in show()/status()/clip()/retry(), then wraps the result in its own
 * abort_unless(..., 404) rather than calling authorize() — Laravel's default
 * AuthorizationException maps to 403, and the product decision is that a
 * stranger's analysis 404s instead, so as not to reveal it exists (E15).
 *
 * AnalysisController::index() expresses the same rule for a list (no
 * single model to Gate against) via Analysis::scopeOwnedBy() — keep that
 * scope in sync with view() below if this rule ever grows a second clause.
 */
class AnalysisPolicy
{
    public function view(User $user, Analysis $analysis): bool
    {
        return $user->id === $analysis->user_id;
    }
}
