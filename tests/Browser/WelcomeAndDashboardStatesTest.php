<?php

namespace Tests\Browser;

use App\Models\Analysis;
use App\Models\User;
use Carbon\CarbonInterface;
use Laravel\Dusk\Browser;
use RuntimeException;
use Tests\DuskTestCase;

class WelcomeAndDashboardStatesTest extends DuskTestCase
{
    /**
     * Desktop and mobile viewport sizes shared by every screenshot below —
     * one desktop size, one mobile size, per plan.md Phase 4's contract.
     */
    private const DESKTOP_WIDTH = 1280;

    private const DESKTOP_HEIGHT = 800;

    private const MOBILE_WIDTH = 390;

    private const MOBILE_HEIGHT = 844;

    /**
     * welcome.tsx's primary CTA: the hero's (not the header's) "Zarejestruj
     * się" button — scoped to <main> so it never matches the header's own
     * `a[href="/register"]` link.
     */
    private const PRIMARY_CTA_SELECTOR = 'main a[href="/register"]';

    /**
     * The 7-state visual gate for both rebuilt pages (plan.md Phase 4 item
     * 2): welcome.tsx's default/hover/focus-visible at desktop + mobile, and
     * dashboard.tsx's empty/populated states at desktop + mobile. `disabled`,
     * `error` and `loading` are N/A on both pages (no forms, no client-side
     * async fetch — Inertia server-renders props directly) and are not
     * screenshotted here; see the implementation report for the full
     * state-by-state verification.
     */
    public function test_welcome_and_dashboard_states_render_at_each_width(): void
    {
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user) {
            // welcome.tsx — guest only; Phase 1's `guest` middleware means an
            // authenticated visitor never reaches this page.
            $browser->visit('/')
                ->resize(self::DESKTOP_WIDTH, self::DESKTOP_HEIGHT)
                ->screenshot('welcome-desktop')
                ->resize(self::MOBILE_WIDTH, self::MOBILE_HEIGHT)
                ->screenshot('welcome-mobile')
                ->resize(self::DESKTOP_WIDTH, self::DESKTOP_HEIGHT);

            // hover — Button's own `hover:bg-primary/90` (default variant).
            $browser->mouseover(self::PRIMARY_CTA_SELECTOR)
                ->screenshot('welcome-desktop-hover');

            // focus-visible — Button's own `focus-visible:ring-ring/50`.
            // Tabs from the top of the page until the primary CTA itself
            // (not the header's identical-href link) is the focused
            // element, rather than hardcoding a tab count that would break
            // if the page ever gains or loses a focusable element earlier
            // in the DOM.
            $this->tabUntilFocused($browser, self::PRIMARY_CTA_SELECTOR);
            $browser->screenshot('welcome-desktop-focus-visible');

            // dashboard.tsx — empty state: a brand-new player, zero analyses.
            $browser->loginAs($user)
                ->visit('/dashboard')
                ->resize(self::DESKTOP_WIDTH, self::DESKTOP_HEIGHT)
                ->screenshot('dashboard-empty-desktop')
                ->resize(self::MOBILE_WIDTH, self::MOBILE_HEIGHT)
                ->screenshot('dashboard-empty-mobile');

            // dashboard.tsx — populated state: one succeeded analysis (shows
            // the verdict text) and one still-pending one (shows the
            // "Oczekująca" badge with no verdict text) — both card branches
            // in one screenshot.
            $this->makeAnalysis($user, 'dusk-states-succeeded', Analysis::STATUS_SUCCEEDED, 'foul', now()->subMinutes(5));
            $this->makeAnalysis($user, 'dusk-states-pending', Analysis::STATUS_PENDING, null, now());

            $browser->visit('/dashboard')
                ->resize(self::DESKTOP_WIDTH, self::DESKTOP_HEIGHT)
                ->screenshot('dashboard-populated-desktop')
                ->resize(self::MOBILE_WIDTH, self::MOBILE_HEIGHT)
                ->screenshot('dashboard-populated-mobile');
        });
    }

    /**
     * Presses Tab from the top of the page until the element matching
     * `$selector` is the document's active element, then leaves it focused
     * for the caller to screenshot. Resolving by "which element is focused
     * now" instead of a fixed tab count keeps this test honest about actual
     * keyboard tab order (the same thing plan.md's manual verification 4.5
     * checks by hand) without being brittle to an earlier focusable element
     * being added or removed.
     */
    private function tabUntilFocused(Browser $browser, string $selector, int $maxTabs = 10): void
    {
        for ($i = 0; $i < $maxTabs; $i++) {
            $browser->keys('', '{tab}');

            $isFocused = $browser->script(
                "return document.activeElement ? document.activeElement.matches('{$selector}') : false;"
            )[0];

            if ($isFocused) {
                return;
            }
        }

        throw new RuntimeException("Could not reach [{$selector}] via keyboard Tab within {$maxTabs} presses.");
    }

    private function makeAnalysis(
        User $user,
        string $seed,
        string $status,
        ?string $verdict,
        CarbonInterface $createdAt,
    ): Analysis {
        $analysis = Analysis::create([
            'user_id' => $user->id,
            'status' => $status,
            'path' => $user->id.'/'.$seed.'.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $seed),
        ]);

        $analysis->verdict = $verdict;
        $analysis->created_at = $createdAt;
        $analysis->save();

        return $analysis;
    }
}
