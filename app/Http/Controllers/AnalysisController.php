<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAnalysisRequest;
use App\Models\Analysis;
use App\Support\ClipDiskUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalysisController extends Controller
{
    /**
     * Validate and store an uploaded clip, then hand off to the (Phase 3)
     * analysis pipeline. Phase 1 only creates the pending row — no job is
     * dispatched yet.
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

        $filename = Str::ulid().'.'.$file->getClientOriginalExtension();

        $path = Storage::disk('clips')->putFileAs(
            (string) $request->user()->id,
            $file,
            $filename,
        );

        $analysis = Analysis::create([
            'user_id' => $request->user()->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => $sha256,
        ]);

        return to_route('analyses.show', $analysis);
    }

    /**
     * Render the analysis result page. resources/js/pages/analyses/show.tsx
     * is Phase 4 scope and doesn't exist yet — this render call is expected
     * to point at a page the frontend hasn't built.
     */
    public function show(Request $request, Analysis $analysis): Response
    {
        abort_unless($analysis->user_id === $request->user()->id, 404);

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
        abort_unless($analysis->user_id === $request->user()->id, 404);

        return response()->json($this->serialize($analysis));
    }

    /**
     * Serve the stored clip privately. BinaryFileResponse supports HTTP
     * Range natively for local files. A stranger's clip 404s (not 403) so
     * we don't reveal that the analysis exists (E15).
     */
    public function clip(Request $request, Analysis $analysis): BinaryFileResponse
    {
        abort_unless($analysis->user_id === $request->user()->id, 404);

        return response()->file(Storage::disk('clips')->path($analysis->path));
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
            'cannot_assess_reason' => $analysis->cannot_assess_reason,
            'error_code' => $analysis->error_code,
            'retryable' => $analysis->isRetryable(),
        ];
    }
}
