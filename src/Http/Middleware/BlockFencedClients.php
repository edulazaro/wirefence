<?php

namespace EduLazaro\Wirefence\Http\Middleware;

use Closure;
use EduLazaro\Wirefence\Fence;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a blocked address away from the whole application, first of all middleware, so it costs
 * one cache lookup and never reaches a session, the database or Livewire.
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
