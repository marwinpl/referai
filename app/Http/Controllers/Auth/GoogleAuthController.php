<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to Google's OAuth consent screen.
     */
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the callback from Google's OAuth consent screen.
     */
    public function callback(Request $request): RedirectResponse
    {
        // The user clicked "Cancel" on Google's consent screen, or Google
        // reported some other OAuth-level error. Bounce back to login
        // instead of letting Socialite blow up on a missing `code`.
        if ($request->query('error')) {
            return to_route('login')->with('google_error', 'Logowanie przez Google zostało anulowane.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            // The `state` param didn't match (expired session, replayed
            // callback URL, CSRF attempt) — never trust it blindly.
            return to_route('login')->with('google_error', 'Sesja logowania przez Google wygasła. Spróbuj zalogować się ponownie.');
        } catch (Throwable) {
            return to_route('login')->with('google_error', 'Logowanie przez Google nie powiodło się. Spróbuj ponownie.');
        }

        $email = $googleUser->getEmail();

        if (! $email) {
            return to_route('login')->with('google_error', 'Google nie udostępniło adresu e-mail. Sprawdź ustawienia konta Google i spróbuj ponownie.');
        }

        $user = $this->findOrLinkUser($googleUser, $email);

        if (! $user) {
            return to_route('login')->with('google_error', 'Nie udało się zalogować przez Google — adres e-mail nie jest zweryfikowany przez Google.');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return to_route('dashboard');
    }

    /**
     * Find the local user for this Google identity, creating or linking one
     * as needed. Returns null when linking is refused (unverified email).
     */
    private function findOrLinkUser(SocialiteUser $googleUser, string $email): ?User
    {
        if ($user = User::where('google_id', $googleUser->getId())->first()) {
            return $user;
        }

        // Google's `email_verified` reflects Google's own verification of
        // the address, independent of anything in our database. We require
        // it before creating or linking any account so a Google login can
        // never be spoofed for an address the requester doesn't control.
        if (! $this->googleEmailIsVerified($googleUser)) {
            return null;
        }

        $existing = User::where('email', $email)->first();

        if ($existing) {
            // Account-takeover guard: someone may have registered this email
            // with a password before its real owner ever signed in with
            // Google (Fortify registration doesn't require email
            // verification in this MVP). Proving ownership via a
            // Google-verified email is our signal to take the account back:
            // invalidate whatever password is set and kill any other active
            // sessions before linking, so the original registrant loses
            // access.
            $existing->forceFill([
                'google_id' => $googleUser->getId(),
                'password' => Str::random(64),
                'email_verified_at' => $existing->email_verified_at ?? now(),
            ])->save();

            DB::table('sessions')->where('user_id', $existing->id)->delete();

            return $existing;
        }

        // forceFill, not create(): email_verified_at and google_id are
        // deliberately outside the model's mass-assignable attribute list
        // (see #[Fillable] on User) so no ordinary request-bound input can
        // set them.
        $user = (new User)->forceFill([
            'name' => $googleUser->getName() ?: $email,
            'email' => $email,
            // Google is the only login path for this account for now
            // (password reset is disabled in the MVP, see Faza 3 notes);
            // a random, never-communicated password just satisfies the
            // NOT NULL column.
            'password' => Str::random(64),
            'google_id' => $googleUser->getId(),
            'email_verified_at' => now(),
        ]);
        $user->save();

        return $user;
    }

    private function googleEmailIsVerified(SocialiteUser $googleUser): bool
    {
        return (bool) Arr::get($googleUser->getRaw(), 'email_verified', false);
    }
}
