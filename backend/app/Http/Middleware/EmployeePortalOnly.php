<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logins with the "employee" role (and no custom role granting more) only use My workspace in /staff:
 * any other page in the panel sends them back to it.
 */
class EmployeePortalOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u instanceof User && $u->role === User::ROLE_EMPLOYEE && ! $u->role_id) {
            $base = trim((string) Filament::getCurrentPanel()?->getPath(), '/');
            $path = trim($request->path(), '/');
            $allowed = $path === $base.'/me' || str_starts_with($path, $base.'/me/') || $path === $base.'/logout';
            if (! $allowed) {
                return redirect()->to(url($base.'/me'));
            }
        }

        return $next($request);
    }
}
