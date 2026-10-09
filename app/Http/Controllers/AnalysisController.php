<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAnalysisRequest;
use App\Jobs\AnalyzeClip;
use App\Models\Analysis;
use App\Models\MatchFolder;
use App\Support\ClipDiskUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalysisController extends Controller
{
    /**
     * Render the upload form. Passes the requesting user's own folders so
     * the picker (Phase 3) has something to render.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('analyses/create', [
            'matchFolders' => MatchFolder::query()->ownedBy($request->user())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Validate and store an uploaded clip, then dispatch the analysis
     * pipeline (Phase 3) on the created row.
     */
    public function store(StoreAnalysisRequest $request, ClipDiskUsage $diskUsage): RedirectResponse
    {
        $file = $request->file('clip');
        $sha256 = hash_file('sha256', $file->getRealPath());

        $existing = Analysis::query()
            ->where('user_id', $request->user()->id)
            ->where('sha256', $sha256)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->first();

        if ($existing) {
            return to_route('analyses.show', $existing);
        }

        $percentUsed = $diskUsage->percentUsed();

        if ($percentUsed !== null && $percentUsed > 90) {
            throw ValidationException::withMessages([
                'clip' => 'Za mało miejsca na dysku, spróbuj później.',
            ]);
        }

        $matchFolderId = $this->resolveMatchFolderId($request);

        // Row created BEFORE the file is written (not after) so
        // clips:sweep-orphans — which deletes any file on the `clips` disk
        // with no matching Analysis.path — can never observe this file
        // mid-upload and delete it out from under a request that's about to
        // reference it (plan review F4).
        $filename = Str::ulid().'.'.$file->getClientOriginalExtension();
        $path = $request->user()->id.'/'.$filename;

        $analysis = Analysis::create([
            'user_id' => $request->user()->id,
            'match_folder_id' => $matchFolderId,
            'status' => Analysis::STATUS_PENDING,
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => $sha256,
        ]);

        Storage::disk('clips')->putFileAs(
            (string) $request->user()->id,
            $file,
            $filename,
        );

        AnalyzeClip::dispatch($analysis->id);

        return to_route('analyses.show', $analysis);
    }

    /**
     * Render the history list: the authenticated user's own analyses,
     * grouped by match folder (plus an "unassigned" group), each group
     * ordered so the group whose newest clip is most recent appears first.
     * No pagination cap — matches the PRD's small expected data volume.
     * Ownership is enforced via Analysis::scopeOwnedBy() (not a per-row
     * Gate call) since there's no single model to authorize against here —
     * see that scope's docblock for how it stays in sync with
     * AnalysisPolicy::view().
     */
    public function index(Request $request): Response
    {
        $analyses = Analysis::query()
            ->ownedBy($request->user())
            ->with('matchFolder')
            ->latest()
            ->get();

        $groups = $analyses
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
            ->values();

        return Inertia::render('analyses/index', [
            'groups' => $groups,
        ]);
    }

    /**
     * Render the analysis result page.
     */
    public function show(Request $request, Analysis $analysis): Response
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $analysis), 404);

        return Inertia::render('analyses/show', [
            'analysis' => $this->serialize($analysis),
        ]);
    }

    /**
     * JSON endpoint polled by the (Phase 4) frontend while an analysis is
     * pending/processing.
     */
    public function status(Request $request, Analysis $analysis): JsonResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $analysis), 404);

        return response()->json($this->serialize($analysis));
    }

    /**
     * Serve the stored clip privately. BinaryFileResponse supports HTTP
     * Range natively for local files. A stranger's clip 404s (not 403) so
     * we don't reveal that the analysis exists (E15).
     */
    public function clip(Request $request, Analysis $analysis): BinaryFileResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $analysis), 404);

        return response()->file(Storage::disk('clips')->path($analysis->path));
    }

    /**
     * Re-run the analysis pipeline on the already-uploaded clip — no
     * re-upload. Only allowed for the outcomes Analysis::isRetryable()
     * considers transient (interrupted / rate_limited / daily_cap_exceeded);
     * a retry started the same day a daily cap was hit will legitimately
     * hit that same cap again — expected, not a bug.
     */
    public function retry(Request $request, Analysis $analysis): RedirectResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $analysis), 404);
        abort_unless($analysis->isRetryable(), 403, 'Ta analiza nie może zostać ponowiona.');

        $analysis->status = Analysis::STATUS_PENDING;
        $analysis->verdict = null;
        $analysis->reasoning = null;
        $analysis->law_reference = null;
        $analysis->confidence = null;
        $analysis->cannot_assess_reason = null;
        $analysis->error_code = null;
        $analysis->started_at = null;
        $analysis->finished_at = null;
        $analysis->save();

        AnalyzeClip::dispatch($analysis->id);

        return to_route('analyses.show', $analysis);
    }

    /**
     * New-name lookup-or-create takes precedence over an existing-id
     * selection — the frontend only ever sends one, per the Radix
     * Select/Input name split Phase 3 builds. The case-insensitive lookup
     * is not wrapped in a transaction or backed by a case-folded unique
     * index: an exact-duplicate-name race is an accepted gap, not solved
     * here.
     */
    private function resolveMatchFolderId(StoreAnalysisRequest $request): ?int
    {
        $newName = $request->validated('new_match_folder_name');

        if ($newName !== null) {
            $folder = MatchFolder::query()
                ->ownedBy($request->user())
                ->whereRaw('LOWER(name) = ?', [Str::lower($newName)])
                ->first();

            if (! $folder) {
                $folder = MatchFolder::create([
                    'user_id' => $request->user()->id,
                    'name' => $newName,
                ]);
            }

            return $folder->id;
        }

        return $request->validated('match_folder_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Analysis $analysis): array
    {
        return [
            'id' => $analysis->id,
            'status' => $analysis->status,
            'verdict' => $analysis->verdict,
            'reasoning' => $analysis->reasoning,
            'law_reference' => $analysis->law_reference,
            'confidence' => $analysis->confidence,
            'cannot_assess_reason' => $analysis->cannot_assess_reason,
            'error_code' => $analysis->error_code,
            'retryable' => $analysis->isRetryable(),
        ];
    }

    /**
     * Narrower than serialize(): a list row doesn't act on
     * error_code/retryable directly, so they're left out.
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
