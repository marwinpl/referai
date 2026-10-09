<?php

namespace Tests\Feature\Analyses;

use App\Models\Analysis;
use App\Models\MatchFolder;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Every `component('analyses/index', false)` call below passes `false` for
 * inertia-laravel's on-disk component-file check: `resources/js/pages/
 * analyses/index.tsx` doesn't exist yet (Phase 2 of this change), so this
 * backend-only phase asserts props/ownership/grouping without it.
 */
class BrowseVerdictHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_own_analyses_are_visible_and_another_users_analysis_is_absent(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $ownAnalysis = $this->makeAnalysis($owner, 'own-clip');
        $strangerAnalysis = $this->makeAnalysis($stranger, 'stranger-clip');

        $this->actingAs($owner)
            ->get(route('analyses.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('groups', 1)
                ->where('groups.0.analyses.0.id', $ownAnalysis->id)
                ->has('groups.0.analyses', 1),
            );

        $this->assertNotSame($ownAnalysis->id, $strangerAnalysis->id);
    }

    public function test_analyses_are_ordered_newest_first(): void
    {
        $user = User::factory()->create();

        $older = $this->makeAnalysis($user, 'older-clip', createdAt: now()->subMinutes(10));
        $newer = $this->makeAnalysis($user, 'newer-clip', createdAt: now()->subMinute());

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->where('groups.0.analyses.0.id', $newer->id)
                ->where('groups.0.analyses.1.id', $older->id),
            );
    }

    public function test_a_user_with_no_analyses_sees_an_empty_response(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('groups', 0),
            );
    }

    /**
     * Stranger's analyses and folders must never leak into any group —
     * the ownership regression lock (test-plan.md Risk #2).
     */
    public function test_a_strangers_analyses_and_folders_never_appear_in_any_group(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $ownFolder = MatchFolder::create(['user_id' => $owner->id, 'name' => 'Own Folder']);
        $strangerFolder = MatchFolder::create(['user_id' => $stranger->id, 'name' => 'Stranger Folder']);

        $ownAnalysis = $this->makeAnalysis($owner, 'own-clip', folder: $ownFolder);
        $this->makeAnalysis($stranger, 'stranger-clip', folder: $strangerFolder);
        $this->makeAnalysis($stranger, 'stranger-unassigned-clip');

        $this->actingAs($owner)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('groups', 1)
                ->where('groups.0.folder.id', $ownFolder->id)
                ->where('groups.0.analyses.0.id', $ownAnalysis->id)
                ->has('groups.0.analyses', 1),
            );
    }

    /**
     * Groups are ordered by each group's own most-recent clip, independent
     * of how old the rest of that group's clips are, and independent of
     * folder creation order. Folder B's newest clip is newer than Folder
     * A's newest clip, even though Folder A was created first and has an
     * older clip too — so Folder B must sort first.
     */
    public function test_groups_are_ordered_by_their_own_most_recent_clip(): void
    {
        $user = User::factory()->create();

        $folderA = MatchFolder::create(['user_id' => $user->id, 'name' => 'Folder A']);
        $folderB = MatchFolder::create(['user_id' => $user->id, 'name' => 'Folder B']);

        // Folder A: an old clip and a moderately recent clip.
        $this->makeAnalysis($user, 'a-old', folder: $folderA, createdAt: now()->subDays(5));
        $folderANewest = $this->makeAnalysis($user, 'a-newest', folder: $folderA, createdAt: now()->subHours(2));

        // Folder B: only one clip, but it's the most recent of all.
        $folderBNewest = $this->makeAnalysis($user, 'b-newest', folder: $folderB, createdAt: now()->subMinute());

        // Unassigned: sits strictly between the two folders' newest clips.
        $unassigned = $this->makeAnalysis($user, 'unassigned-clip', createdAt: now()->subHour());

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('groups', 3)
                ->where('groups.0.folder.id', $folderB->id)
                ->where('groups.0.analyses.0.id', $folderBNewest->id)
                ->where('groups.1.folder', null)
                ->where('groups.1.analyses.0.id', $unassigned->id)
                ->where('groups.2.folder.id', $folderA->id)
                ->where('groups.2.analyses.0.id', $folderANewest->id)
                ->has('groups.2.analyses', 2),
            );
    }

    /**
     * The "Bez folderu" (unassigned) group is ordered purely by its own
     * newest clip — not pinned to either end of the group list.
     */
    public function test_unassigned_group_sorts_by_its_own_newest_clip_not_pinned_to_an_end(): void
    {
        $user = User::factory()->create();

        $folder = MatchFolder::create(['user_id' => $user->id, 'name' => 'Only Folder']);

        $folderAnalysis = $this->makeAnalysis($user, 'folder-clip', folder: $folder, createdAt: now()->subHours(3));
        $unassignedAnalysis = $this->makeAnalysis($user, 'unassigned-clip', createdAt: now()->subMinute());

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('groups', 2)
                ->where('groups.0.folder', null)
                ->where('groups.0.analyses.0.id', $unassignedAnalysis->id)
                ->where('groups.1.folder.id', $folder->id)
                ->where('groups.1.analyses.0.id', $folderAnalysis->id),
            );
    }

    /**
     * `confidence` is outside Analysis's #[Fillable(...)] list, so a
     * succeeded row carrying one has to be built via forceCreate() rather
     * than makeAnalysis() (which only produces STATUS_PENDING rows with no
     * verdict) — same forceCreate() pattern AnalysisShowTest uses for the
     * same reason.
     */
    public function test_list_item_includes_confidence_for_a_succeeded_analysis(): void
    {
        $user = User::factory()->create();

        $analysis = Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_SUCCEEDED,
            'verdict' => 'foul',
            'reasoning' => 'Kontakt nogą po piłce, wysokie ryzyko dla przeciwnika.',
            'confidence' => 0.91,
            'path' => $user->id.'/succeeded-clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'succeeded-clip'),
        ]);

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('groups', 1)
                ->where('groups.0.analyses.0.id', $analysis->id)
                ->where('groups.0.analyses.0.confidence', fn ($confidence) => $confidence !== null),
            );
    }

    private function makeAnalysis(
        User $user,
        string $seed,
        ?MatchFolder $folder = null,
        ?CarbonInterface $createdAt = null,
    ): Analysis {
        $analysis = Analysis::create([
            'user_id' => $user->id,
            'match_folder_id' => $folder?->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $user->id.'/'.$seed.'.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $seed),
        ]);

        if ($createdAt !== null) {
            $analysis->created_at = $createdAt;
            $analysis->save();
        }

        return $analysis;
    }
}
