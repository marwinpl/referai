<?php

namespace Tests\Browser;

use App\Models\Analysis;
use App\Models\MatchFolder;
use App\Models\User;
use Carbon\CarbonInterface;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class HistoryFolderSelectionTest extends DuskTestCase
{
    /**
     * Regression test for the key-type bug plan review F1 found (now
     * server-side rather than client-only state): the sidebar's folder nav
     * (NavFolders) and the dashboard's `?folder=` filter must agree on a
     * *string* key, or a numeric folder id would never round-trip.
     *
     * Seeds two folders for one user, each with its own clip. Both clips
     * are visible on the unfiltered dashboard; clicking "Folder A" in the
     * sidebar must filter the list down to just Folder A's clip and
     * update the URL's `?folder=` to Folder A's id.
     */
    public function test_clicking_a_folder_in_the_sidebar_filters_the_dashboard_and_updates_the_url(): void
    {
        $user = User::factory()->create();

        $folderA = MatchFolder::create(['user_id' => $user->id, 'name' => 'Folder A']);
        $folderB = MatchFolder::create(['user_id' => $user->id, 'name' => 'Folder B']);

        $analysisA = $this->makeAnalysis($user, 'folder-a-clip', $folderA, now()->subHours(2));
        $analysisB = $this->makeAnalysis($user, 'folder-b-clip', $folderB, now()->subMinute());

        $this->browse(function (Browser $browser) use ($user, $folderA, $analysisA, $analysisB) {
            $browser->loginAs($user)
                ->visit('/dashboard')
                ->waitFor("[data-testid=\"folder-button-{$folderA->id}\"]");

            // Unfiltered dashboard shows both folders' clips.
            $browser->assertVisible("[data-testid=\"analysis-card-{$analysisA->id}\"]")
                ->assertVisible("[data-testid=\"analysis-card-{$analysisB->id}\"]");

            $browser->click("[data-testid=\"folder-button-{$folderA->id}\"]")
                ->waitUntilMissing("[data-testid=\"analysis-card-{$analysisB->id}\"]");

            // Filtering to Folder A hides Folder B's clip.
            $browser->assertVisible("[data-testid=\"analysis-card-{$analysisA->id}\"]")
                ->assertMissing("[data-testid=\"analysis-card-{$analysisB->id}\"]")
                ->assertQueryStringHas('folder', (string) $folderA->id);
        });
    }

    private function makeAnalysis(
        User $user,
        string $seed,
        MatchFolder $folder,
        CarbonInterface $createdAt,
    ): Analysis {
        $analysis = Analysis::create([
            'user_id' => $user->id,
            'match_folder_id' => $folder->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $user->id.'/'.$seed.'.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $seed),
        ]);

        $analysis->created_at = $createdAt;
        $analysis->save();

        return $analysis;
    }
}
