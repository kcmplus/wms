<?php

namespace App\Http\Controllers\Staff;

use App\Modules\MasterData\Catalog;
use App\Modules\MasterData\CatalogRecords;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MasterController
{
    public function schema(string $kind)
    {
        $table = Catalog::TABLES[$kind];

        return response()->json(['fields' => Catalog::fields($table), 'filters' => Catalog::filters($table), 'options' => CatalogRecords::options($table)]);
    }

    public function index(Request $request, string $kind)
    {
        $table = Catalog::TABLES[$kind];
        $fields = Catalog::fields($table);
        $rules = ['page' => 'sometimes|integer|min:1|max:10000000', 'per_page' => 'sometimes|integer|between:1,100'];
        foreach (Catalog::filters($table) as $key) {
            $rules[$key] = $key === 'active' ? 'sometimes|boolean' : (isset($fields[$key]['source']) ? 'sometimes|integer|min:1' : 'sometimes|string|max:255');
        }
        $params = $request->validate($rules);
        $q = CatalogRecords::query($table);
        foreach (Catalog::filters($table) as $key) {
            if (! isset($params[$key])) {
                continue;
            }
            if ($key === 'barcode') {
                $q->whereIn('sku.id', DB::table('sku_barcode')->select('sku_id')->where('active', true)->where('barcode', $params[$key]));
            } elseif ($key === 'active' || in_array($fields[$key]['type'], ['select', 'reference'], true)) {
                $q->where("$table.$key", $params[$key]);
            } else {
                $q->whereLike("$table.$key", '%'.addcslashes($params[$key], '\\%_').'%');
            }
        }

        return $q->orderByDesc("$table.id")->paginate($params['per_page'] ?? 20);
    }

    public function save(Request $request, string $kind, ?int $id = null)
    {
        $table = Catalog::TABLES[$kind];
        $fields = Catalog::fields($table);
        $rules = array_map(fn ($field) => $field['rules'], $fields);
        if ($id) {
            $rules['revision'] = 'required|integer|min:1';
        }
        $data = $request->validate($rules, [
            'required' => ':attribute不能为空', 'required_if' => ':attribute不能为空', 'max' => ':attribute超出允许长度或范围',
            'timezone' => '请输入有效的 IANA 时区，例如 Asia/Shanghai', 'in' => ':attribute选项无效',
        ], array_map(fn ($field) => $field['label'], $fields));
        try {
            $saved = DB::transaction(function () use ($table, $id, $data, $request) {
                $record = $id ? $this->lockRecord($table, $id, $data['revision']) : null;

                return CatalogRecords::save($table, $data, $record, $request->user()->id);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, '编码或条码在当前归属范围内已被使用');
        }

        return response()->json(['id' => $saved], $id ? 200 : 201);
    }

    public function status(Request $request, string $kind, int $id)
    {
        $table = Catalog::TABLES[$kind];
        $data = $request->validate(['active' => 'required|boolean', 'revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $table, $id, $data) {
            $record = $this->lockRecord($table, $id, $data['revision']);
            $active = (bool) $data['active'];
            if ($active === (bool) $record->active) {
                return;
            }
            if ($active) {
                foreach (['warehouse', 'owner', 'zone'] as $parent) {
                    $key = $parent.'_id';
                    if (isset($record->$key)) {
                        abort_unless(DB::table($parent)->where('id', $record->$key)->where('active', true)->sharedLock()->first(), 409, '请先启用所属档案');
                    }
                }
            } else {
                CatalogRecords::checkUnused($table, $id);
            }
            DB::table($table)->where('id', $id)->update(['active' => $active, 'revision' => $record->revision + 1, 'updated_by' => $request->user()->id, 'updated_at' => now()]);
        }, 3);

        return response()->noContent();
    }

    private function lockRecord(string $table, int $id, int $revision): object
    {
        $record = DB::table($table)->where('id', $id)->lockForUpdate()->first();
        abort_unless($record, 404, '档案不存在');
        abort_if($record->revision !== $revision,409,'档案已被修改，请重新查询后再操作');

        return $record;
    }
}
