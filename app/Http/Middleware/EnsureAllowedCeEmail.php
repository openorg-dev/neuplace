<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAllowedCeEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $email = mb_strtolower(trim((string) $user->email));
        $allowedEmails = config('neuplace.ce.allowed_emails', []);

        if ($email !== '' && in_array($email, $allowedEmails, true)) {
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
