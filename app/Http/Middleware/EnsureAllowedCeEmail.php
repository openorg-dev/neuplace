<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAllowedCeEmail
{
    public static function isAllowedUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $email = mb_strtolower(trim((string) $user->email));
        $allowedEmails = config('neuplace.ce.allowed_emails', []);

        return $email !== '' && in_array($email, $allowedEmails, true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (self::isAllowedUser($user)) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->withErrors([
            'email' => __('Access is restricted to allowed email addresses on this installation.'),
        ]);
    }
}
