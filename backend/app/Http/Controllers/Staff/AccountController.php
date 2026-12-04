<?php

namespace App\Http\Controllers\Staff;

use App\Models\User;
use App\Modules\Access\WorkspaceAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AccountController
{
    public function index()
    {
        $grants = DB::table('operator_scope')->orderBy('warehouse_id')->orderBy('owner_id')->orderBy('role')->get()->groupBy('user_id');

        return ['accounts' => User::orderBy('id')->get(['id', 'name', 'email', 'active', 'is_admin', 'access_revision'])
            ->map(fn (User $user) => $user->toArray() + ['grants' => $grants->get($user->id, [])])];
    }

    public function save(Request $request, WorkspaceAccess $access, ?int $id = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'password' => [$id === null ? 'required' : 'nullable', 'string', 'min:10', 'max:72'],
            'active' => 'required|boolean',
            'access_revision' => [$id === null ? 'nullable' : 'required', 'integer', 'min:1'],
            'grants' => 'present|array',
            'grants.*.owner_id' => 'required|integer|min:1',
            'grants.*.warehouse_id' => 'required|integer|min:1',
            'grants.*.role' => ['required', Rule::in(WorkspaceAccess::ROLES)],
        ]);

        return DB::transaction(function () use ($id, $data, $access) {
            $user = $id === null ? new User : User::lockForUpdate()->findOrFail($id);
            abort_if($user->is_admin, 403, '系统管理员账号由服务器管理');
            if ($id !== null) {
                abort_unless((int) $data['access_revision'] === $user->access_revision, 409, '账号已被更新，请重新加载');
                $user->access_revision++;
            }
            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            if (isset($data['password'])) {
                $user->password = $data['password'];
            }
            $user->active = $data['active'];
            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => '该登录邮箱已被使用']);
            }
            DB::table('operator_scope')->where('user_id', $user->id)->delete();
            $seen = [];
            foreach ($data['grants'] as $grant) {
                $pair = $access->availablePairs()->where('pair.owner_id', $grant['owner_id'])
                    ->where('pair.warehouse_id', $grant['warehouse_id'])->exists();
                $key = implode('/', [$grant['owner_id'], $grant['warehouse_id'], $grant['role']]);
                if (! $pair || isset($seen[$key])) {
                    throw ValidationException::withMessages(['grants' => '请选择有效的货主仓，岗位授权不能重复']);
                }
                $seen[$key] = true;
                DB::table('operator_scope')->insert([
                    'user_id' => $user->id, 'warehouse_id' => $grant['warehouse_id'],
                    'owner_id' => $grant['owner_id'], 'role' => $grant['role'],
                ]);
            }

            return response()->json(['id' => $user->id], $id === null ? 201 : 200);
        });
    }
}
