<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class StaffSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        if (! $user) {
            abort(401, '请先登录');
        }
        if (! $user->active || $request->session()->get('staff_revision') !== $user->access_revision) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401, '账号权限已变更，请重新登录');
        }

        return $next($request)->header('Cache-Control', 'no-store, private');
    }
}
