<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class SocialLoginController extends Controller
{
    public function redirect(string $provider): SymfonyRedirect
    {
        abort_unless(config("services.{$provider}.enabled") === '1', 404);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(config("services.{$provider}.enabled") === '1', 404);

        try {
            $user = $this->resolveUser($provider, Socialite::driver($provider)->user());
        } catch (ValidationException $exception) {
            return redirect()->route('login')->withErrors($exception->errors());
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('login')->withErrors(['username' => 'Sign-in was not completed. Please try again.']);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function resolveUser(string $provider, SocialUser $socialUser): User
    {
        $column = "{$provider}_id";
        $user = User::query()->where($column, $socialUser->getId())->first();

        if ($user) {
            $this->ensureSocialAllowed($user);

            return $user;
        }

        $email = Str::lower((string) $socialUser->getEmail());

        if ($email === '' || ($provider === 'google' && ($socialUser->user['email_verified'] ?? false) !== true)) {
            $this->refuse('That account did not share a verified email address. Please register with email instead.');
        }

        $user = User::query()->where('email', $email)->first();

        if ($user) {
            $this->ensureSocialAllowed($user);

            // Only Google vouches for the address strongly enough to join an existing account.
            if ($provider !== 'google') {
                $this->refuse('An account with this email already exists. Log in with your password.');
            }

            // Whoever registered an unverified account never proved they own the address.
            if (! $user->hasVerifiedEmail()) {
                $user->forceFill(['password' => Str::random(40), 'remember_token' => null]);
            }

            $user->forceFill([$column => $socialUser->getId(), 'email_verified_at' => $user->email_verified_at ?? now()])->save();

            return $user;
        }

        $user = new User([
            'name' => $socialUser->getName() ?: Str::before($email, '@'),
            'username' => $this->uniqueUsername($email),
            'email' => $email,
            'password' => Str::random(40),
        ]);
        $user->forceFill([$column => $socialUser->getId(), 'email_verified_at' => now()])->save();

        event(new Registered($user));

        return $user;
    }

    /** Social sign-in must not become a way around staff passwords or two-factor. */
    private function ensureSocialAllowed(User $user): void
    {
        if ($user->two_factor_confirmed_at || $user->hasRole(['superadmin', 'admin', 'manager', 'coordinator', 'insurance_manager'])) {
            $this->refuse('For your security, log in to this account with your username and password.');
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['username' => $message]);
    }

    private function uniqueUsername(string $email): string
    {
        $base = Str::substr(preg_replace('/[^a-z0-9_]/', '', Str::before($email, '@')) ?: 'user', 0, 20);

        do {
            $username = $base.'_'.Str::lower(Str::random(5));
        } while (User::query()->where('username', $username)->exists());

        return $username;
    }
}
