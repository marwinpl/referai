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
     * Regression test for the key-type bug plan review F1 found: the
     * left-hand folder list's selection state and its `?folder=` URL sync
     * must agree on a *string* key, or a numeric folder id would never
     * round-trip through `URLSearchParams.get('folder')`.
     *
     * Seeds two folders for one user, each with its own clip — "Folder B"
     * is the truly most-recent one (selected by default), "Folder A" is
     * older. Clicking "Folder A" in the left list must swap the
     * right-hand panel to Folder A's clip, hide Folder B's clip, and
     * update the URL's `?folder=` to Folder A's id.
     */
    public function test_clicking_a_folder_swaps_cards_and_updates_the_url(): void
    {
        $user = User::factory()->create();

        $folderA = MatchFolder::create(['user_id' => $user->id, 'name' => 'Folder A']);
        $folderB = MatchFolder::create(['user_id' => $user->id, 'name' => 'Folder B']);

        $analysisA = $this->makeAnalysis($user, 'folder-a-clip', $folderA, now()->subHours(2));
        $analysisB = $this->makeAnalysis($user, 'folder-b-clip', $folderB, now()->subMinute());

        $this->browse(function (Browser $browser) use ($user, $folderA, $folderB, $analysisA, $analysisB) {
            $browser->loginAs($user)
                ->visit('/analyses')
                ->waitFor("[data-testid=\"folder-button-{$folderB->id}\"]");

            // Folder B has the truly most recent clip, so it's selected by
            // default: its card is visible, Folder A's is not in the DOM.
            $browser->assertVisible("[data-testid=\"analysis-card-{$analysisB->id}\"]")
                ->assertMissing("[data-testid=\"analysis-card-{$analysisA->id}\"]");

            $browser->click("[data-testid=\"folder-button-{$folderA->id}\"]")
                ->waitFor("[data-testid=\"analysis-card-{$analysisA->id}\"]");

            // Selecting Folder A swaps the panel: its card now shows,
            // Folder B's no longer does.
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
