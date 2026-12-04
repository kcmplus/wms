<?php

namespace App\Http\Controllers\Staff;

use App\Modules\Access\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SessionController
{
    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        if (! Auth::guard('web')->attempt($credentials + ['active' => true])) {
            abort(401, '邮箱或密码不正确，或账号已停用');
        }
        $request->session()->regenerate();
        $request->session()->put('staff_revision', $request->user()->access_revision);

        return response()->noContent();
    }

    public function show(Request $request, WorkspaceAccess $access)
    {
        $user = $request->user();

        return ['user' => $user->only('id', 'name', 'email', 'is_admin'), 'workspaces' => $access->forUser($user)];
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function workspace(Request $request, WorkspaceAccess $access, int $warehouse, int $owner)
    {
        $pair = $access->forUser($request->user(), $warehouse, $owner)->first();
        abort_unless($pair, 403, '无权访问该货主仓');

        return $pair;
    }
}
