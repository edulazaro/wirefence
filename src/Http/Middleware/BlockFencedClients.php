<?php

namespace EduLazaro\Wirefence\Http\Middleware;

use Closure;
use EduLazaro\Wirefence\Fence;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a blocked address away from the whole application, as the last global middleware, so it
 * costs one cache lookup and never reaches a session, the database or Livewire. Last and not
 * first: behind a proxy, only after Laravel's TrustProxies does the request give the visitor's
 * address, the one Livewire's hooks blocked, and not the proxy's.
 */
class BlockFencedClients
{
    /**
     * @param  Request  $request
     * @param  Closure(Request): Response  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (config('wirefence.enabled') && Fence::isBlocked(Fence::ip($request))) {
            return new Response('', (int) config('wirefence.blocked_status', 403));
        }

        return $next($request);
    }
}
