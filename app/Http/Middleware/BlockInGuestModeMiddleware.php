<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Closes a route while the site runs as a browse-only showcase (GUEST_MODE). */
class BlockInGuestModeMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(config('commerce.guest_mode'), 403, __('ui.guest_mode_closed'));

        return $next($request);
    }
}
