<?php

namespace App\Http\Middleware;

use App\Support\RoleHierarchy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * دروازه ورودی همه Routeهای /admin. کاربر عادی (role=user) هرگز از این نقطه عبور نمی‌کند
 * (معیار پایان Phase 1 در IMPLEMENTATION_PHASES.md: «کاربر به Admin routes دسترسی نداشته باشد»).
 */
class EnsureIsAdminStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! collect($user->getRoleNames())->contains(fn ($role) => RoleHierarchy::isStaffRole($role))) {
            abort(403, __('auth.admin_access_denied'));
        }

        return $next($request);
    }
}
