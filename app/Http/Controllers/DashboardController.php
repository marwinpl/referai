<?php

namespace App\Http\Controllers;

use App\Models\Analysis;
use App\Support\GeminiCostEstimator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Render the dashboard: the player's own analyses grouped by match
     * folder (same grouping Phase 2's standalone Historia page used to
     * own, before it was folded in here), plus summary stats across *all*
     * of the player's analyses regardless of the `?folder=` filter below.
     * Ownership is enforced via Analysis::scopeOwnedBy() — see that
     * scope's docblock.
     */
    public function index(Request $request, GeminiCostEstimator $costEstimator): Response
    {
        $folder = $request->query('folder');

        $analysesQuery = Analysis::query()
            ->ownedBy($request->user())
            ->with('matchFolder')
            ->latest();

        if ($folder === 'unassigned') {
            $analysesQuery->whereNull('match_folder_id');
        } elseif (is_numeric($folder)) {
            $analysesQuery->where('match_folder_id', (int) $folder);
        }

        $groups = $this->groupByFolder($analysesQuery->get());

        return Inertia::render('dashboard', [
            'groups' => $groups,
            'activeFolder' => is_string($folder) ? $folder : null,
            'stats' => $this->buildStats($request, $costEstimator),
        ]);
    }

    /**
     * @return array{total: int, unresolved: int, estimatedCostUsd: float}
     */
    private function buildStats(Request $request, GeminiCostEstimator $costEstimator): array
    {
        $own = Analysis::query()->ownedBy($request->user());

        return [
            'total' => $own->clone()->count(),
            'unresolved' => $own->clone()->whereIn('status', [
                Analysis::STATUS_FAILED,
                Analysis::STATUS_CANNOT_ASSESS,
            ])->count(),
            'estimatedCostUsd' => $costEstimator->estimateUsd(
                (int) $own->clone()->sum('prompt_tokens'),
                (int) $own->clone()->sum('completion_tokens'),
            ),
        ];
    }

    /**
     * Groups analyses by match folder (plus an "unassigned" group), each
     * group ordered so the group whose newest clip is most recent appears
     * first. Moved verbatim from the former AnalysisController::index().
     *
     * @param  Collection<int, Analysis>  $analyses
     * @return array<int, array{folder: array{id: int, name: string}|null, analyses: array<int, array<string, mixed>>}>
     */
    private function groupByFolder($analyses): array
    {
        return $analyses
            ->groupBy(fn (Analysis $analysis) => $analysis->match_folder_id ?? 'unassigned')
            ->map(function ($groupAnalyses) {
                return [
                    'folder' => $groupAnalyses->first()->matchFolder
                        ? ['id' => $groupAnalyses->first()->matchFolder->id, 'name' => $groupAnalyses->first()->matchFolder->name]
                        : null,
                    'analyses' => $groupAnalyses->map(fn (Analysis $analysis) => $this->serializeListItem($analysis))->values(),
                    'sort_key' => $groupAnalyses->max('created_at'),
                ];
            })
            ->sortByDesc('sort_key')
            ->map(fn (array $group) => [
                'folder' => $group['folder'],
                'analyses' => $group['analyses'],
            ])
            ->values()
            ->all();
    }

    /**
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
