<?php

namespace App\Http\Middleware;

use App\Services\Marketing\Attribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A visit with ?utm_campaign=<campaign code> remembers the campaign (for this visit), so a lead made on it counts for the campaign. */
class CaptureCampaign
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->query('utm_campaign')) {
            try {
                if ($id = Attribution::fromCode($request->query('utm_campaign'))) {
                    Attribution::remember($id);
                }
            } catch (\Throwable) {
                // never block a page over tracking
            }
        }

        return $next($request);
    }
}
