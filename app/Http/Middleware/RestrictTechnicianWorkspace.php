<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictTechnicianWorkspace
{
    private const ALLOWED_ROUTES = [
        'app.global-search',
        'app.dealer-info.icon',
        'app.technician.job-cards.*',
        'app.job-cards.documents.*',
        'app.job-cards.health-check.*',
        'app.profile.*',
        'app.impersonation.stop',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->operationalRole() !== 'technician'
            || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        abort(403);
    }
}
