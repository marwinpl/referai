<?php

namespace App\Policies;

use App\Models\Analysis;
use App\Models\User;

/**
 * Documents the ownership rule for Analysis records. The controller does
 * NOT call authorize()/rely on this class today (it uses abort_unless(...)
 * directly so a stranger's clip 404s instead of 403ing — see
 * AnalysisController). This exists for a future @can on the frontend and
 * because Laravel auto-discovers it by naming convention regardless.
 */
class AnalysisPolicy
{
    public function view(User $user, Analysis $analysis): bool
    {
        return $user->id === $analysis->user_id;
    }
}
