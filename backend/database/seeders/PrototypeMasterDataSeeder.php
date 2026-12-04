<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PrototypeMasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $sample = json_decode(file_get_contents(__DIR__.'/fixtures/prototype-master.json'), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($sample) {
            $warehouses = $owners = $zones = $locations = [];
            foreach ($sample['warehouses'] as $row) {
                $warehouses[$row['code']] = $this->record('warehouse', ['code' => $row['code']], $row);
            }
            foreach ($sample['owners'] as $row) {
                $owners[$row['code']] = $this->record('owner', ['code' => $row['code']], $row);
            }
            foreach ($sample['zones'] as $row) {
                $warehouse = $row['warehouse'];
                unset($row['warehouse']);
                $zones[$warehouse][$row['code']] = $this->record('zone', [
                    'warehouse_id' => $warehouses[$warehouse], 'code' => $row['code'],
                ], $row);
            }
            foreach ($sample['locations'] as $row) {
                $warehouse = $row['warehouse'];
                $zone = $zones[$warehouse][$row['zone']];
                unset($row['warehouse'], $row['zone']);
                $locations[$warehouse][$row['code']] = $this->record('location', [
                    'warehouse_id' => $warehouses[$warehouse], 'code' => $row['code'],
                ], ['zone_id' => $zone, 'name' => $row['code']] + $row);
            }
            foreach ($sample['skus'] as $row) {
                $identity = ['owner_id' => $owners[$row['owner']], 'sku_code' => $row['sku_code']];
                $barcode = $row['barcode'];
                unset($row['owner'], $row['barcode']);
                $created = DB::table('sku')->insertOrIgnore($identity + $row + ['updated_at' => now()]);
                if ($created) {
                    $sku = DB::table('sku')->where($identity)->value('id');
                    $unit = ['sku_id' => $sku, 'unit_code' => $row['base_unit_code']];
                    DB::table('sku_unit')->insert($unit + ['base_unit_code' => $row['base_unit_code'], 'factor' => 1]);
                    DB::table('sku_barcode')->insert($unit + ['owner_id' => $identity['owner_id'], 'barcode' => $barcode, 'is_primary' => true]);
                }
            }
            foreach ($sample['staging'] as $warehouse => $positions) {
                foreach ($positions as $purpose => $code) {
                    $key = ['warehouse_id' => $warehouses[$warehouse], 'purpose' => $purpose];
                    if (DB::table('warehouse_staging_location')->where($key)->exists()) {
                        continue;
                    }
                    $location = $locations[$warehouse][$code];
                    if (! DB::table('location')->where($key)->where('id', $location)->where('active', true)->exists()) {
                        throw new RuntimeException("样例暂存位 {$warehouse} / {$code} 已停用或用途不匹配。");
                    }
                    DB::table('warehouse_staging_location')->insertOrIgnore($key + ['location_id' => $location]);
                }
            }
            foreach ($sample['workspaces'] as [$warehouse, $owner]) {
                DB::table('owner_warehouse')->insertOrIgnore(['warehouse_id' => $warehouses[$warehouse], 'owner_id' => $owners[$owner]]);
            }
        });
    }

    private function record(string $table, array $identity, array $attributes): int
    {
        DB::table($table)->insertOrIgnore($identity + $attributes + ['updated_at' => now()]);

        return DB::table($table)->where($identity)->value('id');
    }
}
