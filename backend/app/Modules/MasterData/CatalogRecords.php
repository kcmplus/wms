<?php

namespace App\Modules\MasterData;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CatalogRecords
{
    public static function query(string $table): Builder
    {
        $q = DB::table($table)->leftJoin('users as editor', 'editor.id', '=', "$table.updated_by")
            ->select("$table.*", 'editor.name as editor_name');
        if ($table === 'sku') {
            $q->addSelect(['barcode' => DB::table('sku_barcode')->select('barcode')
                ->whereColumn('sku_id', 'sku.id')->where('active', true)->where('is_primary', true)]);
        }
        if ($table === 'warehouse') {
            foreach (['receiving', 'shipping'] as $purpose) {
                $q->addSelect([$purpose.'_location_id' => DB::table('warehouse_staging_location')->select('location_id')
                    ->whereColumn('warehouse_id', 'warehouse.id')->where('purpose', $purpose)]);
            }
        }

        return $q;
    }

    public static function options(string $table): array
    {
        $sources = array_filter(array_column(Catalog::fields($table), 'source'));
        $result = [];
        foreach ($sources as $source) {
            $query = match ($source) {
                'owners' => DB::table('owner')->select('id', 'code', 'name', 'active'),
                'warehouses' => DB::table('warehouse')->select('id', 'code', 'name', 'active'),
                'zones' => DB::table('zone')->select('id', 'code', 'name', 'active', 'warehouse_id'),
                default => DB::table('location')->select('id', 'code', 'name', 'active', 'warehouse_id')->where('purpose', $source),
            };
            $result[$source] = $query->orderBy('code')->get();
        }

        return $result;
    }

    public static function save(string $table, array $data, ?object $record, int $user): int
    {
        $id = $record?->id;
        $fields = Catalog::fields($table);
        foreach ($fields as $key => $field) {
            if ($record && ($field['fixed'] ?? false)) {
                abort_if((string) $record->$key !== (string) $data[$key], 422, $field['label'].'建档后不可修改');
            }
        }
        foreach (['warehouse_id' => 'warehouse', 'zone_id' => 'zone', 'owner_id' => 'owner'] as $key => $parent) {
            if (! isset($data[$key])) {
                continue;
            }
            $query = DB::table($parent)->where('id', $data[$key])->where('active', true);
            if ($parent === 'zone') {
                $query->where('warehouse_id', $data['warehouse_id']);
            }
            abort_unless($query->sharedLock()->first(), 422, $fields[$key]['label'].'不存在、已停用或归属不匹配');
        }
        if ($table === 'sku') {
            abort_if($data['expiry_tracked'] && ! $data['lot_tracked'], 422, '启用效期管理时必须启用批次管理');
            if ($record && ($record->lot_tracked != $data['lot_tracked'] || $record->expiry_tracked != $data['expiry_tracked'])) {
                abort_if(DB::table('stock_balance')->where('sku_id', $id)->exists() || DB::table('inbound_line')->where('sku_id', $id)->exists(), 409, '商品已有库存或入库记录，不能更改追溯口径');
            }
        }
        if ($table === 'location') {
            $data['name'] ??= $data['code'];
            abort_if(($data['location_type'] === 'staging') !== ($data['purpose'] !== 'storage'), 422, '暂存货位须选择收货或出库暂存用途，其他货位请选择存储');
            if ($record && $data['purpose'] !== $record->purpose) {
                self::checkUnused('location', $id);
            }
        }
        $barcode = $data['barcode'] ?? null;
        $staging = [];
        foreach (['receiving', 'shipping'] as $purpose) {
            $staging[$purpose] = $data[$purpose.'_location_id'] ?? null;
            unset($data[$purpose.'_location_id']);
        }
        unset($data['barcode'], $data['revision']);
        $data['updated_at'] = now();
        $data['updated_by'] = $user;
        if ($record) {
            DB::table($table)->where('id', $id)->update($data + ['revision' => $record->revision + 1]);
        } else {
            $id = DB::table($table)->insertGetId($data);
        }
        if ($table === 'sku') {
            if (! $record) {
                DB::table('sku_unit')->insert(['sku_id' => $id, 'base_unit_code' => $data['base_unit_code'], 'unit_code' => $data['base_unit_code'], 'factor' => 1]);
            }
            self::setBarcode($id, $data, $barcode);
        }
        if ($table === 'warehouse') {
            foreach ($staging as $purpose => $location) {
                $key = ['warehouse_id' => $id, 'purpose' => $purpose];
                if (! $location) {
                    DB::table('warehouse_staging_location')->where($key)->delete();

                    continue;
                }
                abort_unless(DB::table('location')->where($key)->where('active', true)->where('id', $location)->sharedLock()->first(), 422, '请选择本仓库已启用且用途匹配的暂存货位');
                DB::table('warehouse_staging_location')->upsert([$key + ['location_id' => $location]], ['warehouse_id', 'purpose'], ['location_id']);
            }
        }

        return $id;
    }

    private static function setBarcode(int $id, array $data, ?string $barcode): void
    {
        $primary = DB::table('sku_barcode')->where('sku_id', $id)->where('is_primary', true)->where('active', true);
        if ($primary->value('barcode') === $barcode) {
            return;
        }
        $primary->update(['active' => false, 'is_primary' => false]);
        if ($barcode !== null) {
            $existing = DB::table('sku_barcode')->where('owner_id', $data['owner_id'])->where('barcode', $barcode)->where('active', true)->first();
            if ($existing) {
                abort_unless($existing->sku_id === $id && $existing->unit_code === $data['base_unit_code'], 409, '该货主下条码已绑定其他商品或包装单位');
                DB::table('sku_barcode')->where('id', $existing->id)->update(['is_primary' => true]);
            } else {
                DB::table('sku_barcode')->insert(['sku_id' => $id, 'owner_id' => $data['owner_id'], 'unit_code' => $data['base_unit_code'], 'barcode' => $barcode, 'is_primary' => true]);
            }
        }
    }

    public static function checkUnused(string $table, int $id): void
    {
        $children = match ($table) {
            'warehouse' => ['zone', 'container'], 'owner' => ['sku', 'container'], 'zone' => ['location'], default => [],
        };
        foreach ($children as $child) {
            abort_if(DB::table($child)->where($table.'_id', $id)->where('active', true)->exists(), 409, '仍有启用的下级档案，请先处理');
        }
        if ($table === 'zone') {
            return;
        }
        $key = $table.'_id';
        abort_if(DB::table('stock_balance')->where($key, $id)->where('on_hand_qty', '>', 0)->exists(), 409, '档案仍有在库库存');
        $putaway = DB::table('putaway_line as l')->join('putaway_order as p', 'p.id', '=', 'l.putaway_id')->where('p.status', '<>', 'completed');
        if ($table === 'location') {
            abort_if(DB::table('warehouse_staging_location')->where('location_id', $id)->exists(), 409, '该货位已配置为仓库默认暂存位');
            abort_if(DB::table('container')->where('current_location_id', $id)->where('active', true)->exists(), 409, '该货位仍有容器');
            $putaway->leftJoin('stock_balance as b', 'b.id', '=', 'l.source_balance_id')
                ->where(fn ($q) => $q->where('l.suggested_location_id', $id)->orWhere('b.location_id', $id));
        } else {
            $inbound = DB::table('inbound_order as i')->whereIn('i.status', ['pending', 'receiving']);
            if ($table === 'sku') {
                $inbound->join('inbound_line as l', 'l.inbound_id', '=', 'i.id')->where('l.sku_id', $id);
            } else {
                $inbound->where("i.$key", $id);
            }
            abort_if($inbound->exists(), 409, '存在未结案的入库单');
            $putaway->where("l.$key", $id);
        }
        abort_if($putaway->exists(), 409, '存在未完成的上架任务');
    }
}
