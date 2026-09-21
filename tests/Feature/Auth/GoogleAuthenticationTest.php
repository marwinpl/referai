<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect_sends_the_user_to_google()
    {
        $response = $this->get(route('auth.google.redirect'));

        $response->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', $response->headers->get('Location'));
    }

    public function test_new_user_is_created_from_a_verified_google_account()
    {
        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('google-user-1', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_existing_user_with_matching_google_id_logs_in()
    {
        $user = User::factory()->create([
            'email' => 'jane@example.com',
            'google_id' => 'google-user-1',
        ]);

        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_login_refuses_to_link_an_unverified_email()
    {
        User::factory()->create(['email' => 'jane@example.com']);

        Socialite::fake('google', $this->fakeGoogleUser(['email_verified' => false]));

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
    }

    public function test_google_login_links_an_existing_password_account_and_invalidates_its_password()
    {
        $existing = User::factory()->create([
            'email' => 'jane@example.com',
            'google_id' => null,
        ]);
        $oldPasswordHash = $existing->password;

        // A stray session belonging to the pre-existing (possibly
        // attacker-controlled) account must not survive the takeover.
        DB::table('sessions')->insert([
            'id' => 'stray-session',
            'user_id' => $existing->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode('irrelevant'),
            'last_activity' => time(),
        ]);

        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($existing->fresh());

        $existing->refresh();
        $this->assertSame('google-user-1', $existing->google_id);
        $this->assertNotSame($oldPasswordHash, $existing->password);
        $this->assertDatabaseMissing('sessions', ['id' => 'stray-session']);
    }

    public function test_consent_denial_redirects_to_login_without_a_server_error()
    {
        $response = $this->get(route('auth.google.callback', ['error' => 'access_denied']));

        $response->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
    }

    public function test_expired_oauth_state_redirects_to_login_without_a_server_error()
    {
        Socialite::shouldReceive('driver')
            ->with('google')
            ->andThrow(new InvalidStateException);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
    }

    public function test_missing_email_from_google_redirects_to_login_without_a_server_error()
    {
        Socialite::fake('google', $this->fakeGoogleUser(['email' => null]));

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('login', absolute: false));
        $this->assertGuest();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeGoogleUser(array $overrides = []): SocialiteUser
    {
        return SocialiteUser::fake(array_merge([
            'id' => 'google-user-1',
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'email_verified' => true,
        ], $overrides));
    }
}
