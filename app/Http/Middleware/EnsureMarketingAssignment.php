<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMarketingAssignment
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isActive() && ($user->isOwner() || $user->isSuperAdmin() || $user->hasValidMarketingAssignment()), 403,
            'Penugasan role, tim, atau channel tidak valid. Hubungi Superadmin; data tidak diubah otomatis.');

        return $next($request);
    }
}
