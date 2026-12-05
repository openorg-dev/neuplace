<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict topic pages to users who enabled Auto Tagging, because tags are
 * stored on the shared source record.
 */
class EnsureAutoTagging
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->usesAutoTagging()) {
            abort(404);
        }

        return $next($request);
    }
}
