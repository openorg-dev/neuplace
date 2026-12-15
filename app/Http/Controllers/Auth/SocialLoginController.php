<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialLoginController extends Controller
{
    /**
     * Redirect the user to the Google authentication page.
     */
    public function redirect(Request $request)
    {
        $callbackOrigin = $this->callbackOriginIfDifferentHost($request);

        if ($callbackOrigin !== null) {
            return redirect()->away($callbackOrigin.route('google.login', ['host_checked' => 1], absolute: false));
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Redirect an authenticated user to Google to re-authenticate.
     */
    public function reauth(Request $request)
    {
        session(['google_reauth_user_id' => Auth::id()]);

        return Socialite::driver('google')
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    /**
     * Obtain the user information from Google.
     */
    public function callback(Request $request)
    {
        if (Auth::check()) {
            if (! $this->isAllowedInCe(Auth::user()?->email)) {
                return $this->denyCeAccess($request);
            }

            if (session('google_reauth_user_id') !== Auth::id()) {
                session()->forget('google_reauth_user_id');

                return redirect()->intended(route('updates.index', absolute: false));
            }

            session()->forget('google_reauth_user_id');

            try {
                $googleUser = Socialite::driver('google')->user();
            } catch (\Exception $e) {
                return redirect()->route('settings.index', ['page' => 'profile'])->withErrors([
                    'google_reauth' => __('Failed to authenticate with Google. Please try again.'),
                ]);
            }

            if (! $this->isAllowedInCe($googleUser->getEmail())) {
                return $this->denyCeAccess($request);
            }

            if ($googleUser->getId() !== Auth::user()->google_id) {
                return redirect()->route('settings.index', ['page' => 'profile'])->withErrors([
                    'google_reauth' => __('This Google account does not match your Neuplace account.'),
                ]);
            }

            session()->put('auth.logged_in_at', now()->timestamp);
            session()->regenerate();

            return redirect()->intended(route('settings.index', ['page' => 'profile']));
        }

        try {
            $googleUser = Socialite::driver('google')->user();

            if (! $googleUser->getEmail()) {
                return redirect()->route('login')->withErrors([
                    'email' => __('Google account must have an associated email address.'),
                ]);
            }

            if (! $this->isAllowedInCe($googleUser->getEmail())) {
                return $this->denyCeAccess($request);
            }

            $normalizedEmail = mb_strtolower(trim($googleUser->getEmail()));

            // Check if user already exists
            $user = User::where('google_id', $googleUser->getId())->first();

            if (! $user) {
                $user = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

                if ($user && ! empty($user->google_id) && $user->google_id !== $googleUser->getId()) {
                    return redirect()->route('login')->withErrors([
                        'email' => __('This email is already linked to a different Google account.'),
                    ]);
                }
            }

            $isNewUser = false;

            if ($user) {
                if ($user->email !== $normalizedEmail) {
                    $emailTakenByOther = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])
                        ->where('id', '!=', $user->id)
                        ->exists();

                    if ($emailTakenByOther) {
                        return redirect()->route('login')->withErrors([
                            'email' => __('This email is already linked to a different Google account.'),
                        ]);
                    }

                    $user->email = $normalizedEmail;
                }

                $user->google_id = $googleUser->getId();
                $user->avatar = $googleUser->getAvatar();

                // Security: Pre-Account Takeover Protection
                // If someone else created this account using the victim's email but never verified it,
                // we scramble the password so the attacker can no longer log in with it.
                if (empty($user->email_verified_at)) {
                    $user->email_verified_at = now();
                    $user->password = Hash::make(Str::random(24));
                }

                // Update existing user's google info
                $user->save();
            } else {
                // Create a new user
                $user = User::create([
                    'name' => $googleUser->getName() ?? 'Google User',
                    'email' => $normalizedEmail,
                    'avatar' => $googleUser->getAvatar(),
                    'password' => Hash::make(Str::random(24)),
                ]);

                $user->google_id = $googleUser->getId();
                $user->email_verified_at = now();
                $user->save();

                $isNewUser = true;

                // Fire the Registered event to trigger welcome notifications etc.
                event(new \Illuminate\Auth\Events\Registered($user));
            }

            // Log the user in without forcing "remember me"
            Auth::login($user);

            // Prevent session fixation
            session()->regenerate();

            \Illuminate\Support\Facades\Log::info('Social Login successful for user: '.$user->id);

            // Redirect based on whether it's a new user or not
            if ($isNewUser) {
                return redirect()->route('welcome')->with('success', __('Successfully registered with Google.'));
            }

            return redirect()->intended(route('updates.index', absolute: false));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Socialite Google Login Error: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return redirect()->route('login')->withErrors([
                'email' => __('Failed to authenticate with Google. Please try again.'),
            ]);
        }
    }

    /**
     * Google returns to the configured callback address. If sign-in starts on another host
     * (127.0.0.1 instead of localhost), the session cookie is not sent back and sign-in fails,
     * so it has to start on the callback's host.
     *
     * Only hosts are compared, because cookies ignore ports and a proxy may hide the scheme.
     * The host_checked flag stops a loop when a proxy does not pass on the original host.
     */
    private function callbackOriginIfDifferentHost(Request $request): ?string
    {
        if ($request->boolean('host_checked')) {
            return null;
        }

        $callback = parse_url((string) config('services.google.redirect'));

        if (! is_array($callback) || empty($callback['scheme']) || empty($callback['host'])) {
            return null;
        }

        if (strcasecmp($callback['host'], $request->getHost()) === 0) {
            return null;
        }

        return $callback['scheme'].'://'.$callback['host'].(isset($callback['port']) ? ':'.$callback['port'] : '');
    }

    private function isAllowedInCe(?string $email): bool
    {
        if (! is_string($email) || trim($email) === '') {
            return false;
        }

        $normalized = mb_strtolower(trim($email));

        return in_array($normalized, (array) config('neuplace.ce.allowed_emails', []), true);
    }

    private function denyCeAccess(Request $request)
    {
        if (Auth::check()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return redirect()->route('login')->withErrors([
            'email' => __('Access is restricted to allowed email addresses on this installation.'),
        ]);
    }
}
