<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_privacy_page_is_public()
    {
        $this->get(route('privacy'))->assertOk();
    }

    public function test_terms_page_is_public()
    {
        $this->get(route('terms'))->assertOk();
    }
}
