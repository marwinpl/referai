<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ExampleTest extends DuskTestCase
{
    /**
     * A basic browser test example — updated from the stock "Laravel"
     * assertion (redesign-welcome-page replaced that starter content with
     * ReferAI's own landing page; see WelcomeAndDashboardStatesTest for the
     * full visual gate).
     */
    public function test_basic_example(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/')
                ->assertSee('ReferAI');
        });
    }
}
