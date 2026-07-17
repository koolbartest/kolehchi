<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * کاربر suspended یا banned نباید بتواند اقدامات نیازمند حساب فعال را انجام دهد
 * (PROF-002). این Middleware روی Routeهایی که نیاز به حساب Active دارند اعمال می‌شود؛
 * صفحات صرفاً مشاهده‌ای (پروفایل خود، خروج از حساب) از این قاعده مستثنی‌اند.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            abort(403, __('auth.account_suspended_or_banned'));
        }

        return $next($request);
    }
}
