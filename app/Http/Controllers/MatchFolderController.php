<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMatchFolderRequest;
use App\Models\MatchFolder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MatchFolderController extends Controller
{
    /**
     * Rename a folder. Gated the same way AnalysisController's existing
     * actions already are: a stranger's folder 404s instead of 403ing, so
     * as not to reveal it exists (E15).
     */
    public function update(UpdateMatchFolderRequest $request, MatchFolder $matchFolder): RedirectResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('update', $matchFolder), 404);

        $matchFolder->update(['name' => $request->validated('name')]);

        return to_route('analyses.index');
    }

    /**
     * Delete a folder. Its analyses survive via the existing
     * nullOnDelete() FK cascade — no manual reassignment needed.
     */
    public function destroy(Request $request, MatchFolder $matchFolder): RedirectResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('delete', $matchFolder), 404);

        $matchFolder->delete();

        return to_route('analyses.index');
    }
}
