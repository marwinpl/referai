<?php

namespace App\Http\Controllers;

use App\Models\Analysis;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Render the dashboard with the player's 5 most recent analyses, newest
     * first. Ownership is enforced via Analysis::scopeOwnedBy() — see that
     * scope's docblock (same pattern as AnalysisController::index()).
     */
    public function index(Request $request): Response
    {
        $recentAnalyses = Analysis::query()
            ->ownedBy($request->user())
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (Analysis $analysis) => $this->serializeListItem($analysis))
            ->values();

        return Inertia::render('dashboard', [
            'recentAnalyses' => $recentAnalyses,
        ]);
    }

    /**
     * Same shape as AnalysisController::serializeListItem() — kept as a
     * separate private copy here rather than a shared helper, matching how
     * AnalysisController itself doesn't expose it publicly.
     *
     * @return array<string, mixed>
     */
    private function serializeListItem(Analysis $analysis): array
    {
        return [
            'id' => $analysis->id,
            'status' => $analysis->status,
            'verdict' => $analysis->verdict,
            'reasoning' => $analysis->reasoning,
            'law_reference' => $analysis->law_reference,
            'confidence' => $analysis->confidence,
            'cannot_assess_reason' => $analysis->cannot_assess_reason,
            'created_at' => $analysis->created_at->toISOString(),
        ];
    }
}
