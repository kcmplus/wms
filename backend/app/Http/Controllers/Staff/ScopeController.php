<?php

namespace App\Http\Controllers\Staff;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ScopeController
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'owner_code' => 'required|string|max:64', 'owner_name' => 'required|string|max:160',
            'warehouse_code' => 'required|string|max:64', 'warehouse_name' => 'required|string|max:160',
        ]);

        DB::transaction(function () use ($data) {
            $ids = [];
            foreach (['owner', 'warehouse'] as $table) {
                $code = $data[$table.'_code'];
                $name = $data[$table.'_name'];
                DB::table($table)->insertOrIgnore(compact('code', 'name'));
                $record = DB::table($table)->where('code', $code)->lockForUpdate()->first();
                abort_unless($record && $record->active && $record->name === $name, 409, '编码已停用或与现有名称不一致');
                $ids[$table.'_id'] = $record->id;
            }
            DB::table('owner_warehouse')->insertOrIgnore($ids);
            abort_unless(DB::table('owner_warehouse')->where($ids)->value('active'), 409, '该授权范围已停用');
        });

        return response()->noContent();
    }
}
