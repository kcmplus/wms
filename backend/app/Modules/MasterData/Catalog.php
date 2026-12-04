<?php

namespace App\Modules\MasterData;

/** The same field definitions drive validation, filters and the desktop editor. */
final class Catalog
{
    public const TABLES = ['warehouses' => 'warehouse', 'customers' => 'owner', 'zones' => 'zone', 'locations' => 'location', 'skus' => 'sku'];

    public const TITLES = ['warehouse' => '仓库', 'owner' => '货主', 'zone' => '库区', 'location' => '货位', 'sku' => '商品'];

    private static function field(string $label, string $rules, string $type = 'text', array $extra = []): array
    {
        return ['label' => $label, 'rules' => $rules, 'type' => $type] + $extra;
    }

    private static function choice(string $label, array $options, ?string $default = null): array
    {
        return self::field($label, 'required|string|in:'.implode(',', array_keys($options)), 'select', compact('options', 'default'));
    }

    private static function parent(string $label, string $source): array
    {
        return self::field($label, 'required|integer|min:1', 'reference', ['source' => $source, 'fixed' => true]);
    }

    public static function fields(string $table): array
    {
        $title = self::TITLES[$table];
        $code = $table === 'sku' ? 'sku_code' : 'code';
        $types = ['storage' => '存储', 'picking' => '拣货', 'staging' => '暂存', 'defective' => '不良隔离', 'exception' => '异常处理'];
        $fields = match ($table) {
            'sku' => ['owner_id' => self::parent('所属货主', 'owners')],
            'zone' => ['warehouse_id' => self::parent('所属仓库', 'warehouses')],
            'location' => ['warehouse_id' => self::parent('所属仓库', 'warehouses'), 'zone_id' => self::parent('所属库区', 'zones')],
            default => [],
        };
        $fields[$code] = self::field($title.'编码', 'required|string|max:64', 'text', ['fixed' => true]);
        $fields['name'] = self::field($title.'名称', $table === 'location' ? 'nullable|string|max:160' : 'required|string|max:160');
        if ($table === 'warehouse') {
            $fields += [
                'timezone' => self::field('时区', 'required|timezone|max:64', 'text', ['default' => 'Asia/Shanghai']),
                'currency' => self::field('币别', 'required|regex:/^[A-Z]{3}$/', 'text', ['default' => 'CNY']),
                'unit_system' => self::choice('单位制', ['metric' => '公制（kg/cm）', 'imperial' => '英制（lb/in）'], 'metric'),
                'default_receiving_mode' => self::choice('默认收货方式', ['container' => '按容器／托盘', 'loose' => '散件'], 'container'),
            ];
            foreach (['receiving' => '收货', 'shipping' => '出库'] as $purpose => $label) {
                $fields[$purpose.'_location_id'] = self::field($label.'暂存库位', 'nullable|integer|min:1', 'reference', ['source' => $purpose]);
            }
        }
        if ($table === 'owner') {
            $fields['owner_type'] = self::choice('货主类型', ['internal' => '自营', 'external' => '外部'], 'external');
        }
        if (in_array($table, ['owner', 'warehouse'], true)) {
            foreach (['country' => '国家/地区', 'region' => '省/州', 'city' => '城市', 'district' => '区/县', 'address' => '地址1', 'address2' => '地址2', 'postal_code' => '邮政编码', 'contact_name' => '联系人', 'contact_phone' => '联系电话', 'contact_email' => '联系邮箱'] as $key => $label) {
                $rules = match ($key) {
                    'contact_name' => 'nullable|string|max:120',
                    'contact_phone' => 'nullable|string|max:64',
                    'contact_email' => 'nullable|email|max:255',
                    default => 'nullable|string|max:255',
                };
                $fields[$key] = self::field($label, $rules);
            }
        }
        if ($table === 'zone' || $table === 'location') {
            $fields[$table.'_type'] = self::choice($title.'类型', $types, 'storage');
        }
        if ($table === 'zone') {
            foreach (['mix_sku' => '允许同货主混放 SKU', 'mix_lot' => '允许同 SKU 混放批次', 'mix_quality' => '允许良品与不良品混放', 'allow_battery' => '允许存放电池品'] as $key => $label) {
                $fields[$key] = self::field($label, 'required|boolean', 'switch', ['default' => $key === 'mix_sku']);
            }
        }
        if ($table === 'location') {
            $fields['purpose'] = self::choice('库存用途', ['storage' => '存储', 'receiving' => '收货暂存', 'shipping' => '出库暂存'], 'storage');
            foreach (['putaway_sequence' => '上架顺序号', 'pick_sequence' => '拣货顺序号'] as $key => $label) {
                $fields[$key] = self::field($label, 'nullable|integer|between:0,2147483647', 'number');
            }
            foreach (['rack_row' => '排号', 'rack_column' => '列号', 'rack_level' => '层号'] as $key => $label) {
                $fields[$key] = self::field($label, 'nullable|string|max:64');
            }
            foreach (['fit_small' => '适配轻小件', 'fit_large' => '适配大件', 'fit_irregular' => '适配异形'] as $key => $label) {
                $fields[$key] = self::field($label, 'required|boolean', 'switch', ['default' => false]);
            }
            $fields['lot_policy'] = self::choice('混放批次', ['inherit' => '跟随库区', 'allow' => '允许', 'deny' => '禁止'], 'inherit');
        }
        if ($table === 'sku') {
            $fields += [
                'base_unit_code' => self::field('计量单位', 'required|string|max:32', 'text', ['fixed' => true, 'default' => 'EA']),
                'barcode' => self::field('主条码（基本单位）', 'nullable|string|max:128'),
                'english_name' => self::field('商品名称（英文）', 'nullable|string|max:255'),
                'specification' => self::field('规格描述', 'nullable|string|max:255'),
                'product_form' => self::choice('商品形态', ['small' => '轻小件', 'large' => '大件', 'irregular' => '异形'], 'small'),
            ];
            foreach (['has_battery' => '是否带电', 'sn_tracked' => 'SN 管理', 'lot_tracked' => '批次管理', 'expiry_tracked' => '效期管理'] as $key => $label) {
                $fields[$key] = self::field($label, 'required|boolean', 'switch', ['default' => false]);
            }
            foreach (['shelf_life_days' => '保质期天数', 'receipt_days' => '允许入库天数', 'near_expiry_days' => '临期天数', 'expired_days' => '过期天数'] as $key => $label) {
                $fields[$key] = self::field($label, $key === 'shelf_life_days' ? 'nullable|required_if:expiry_tracked,true|integer|between:1,2147483647' : 'nullable|integer|between:0,2147483647', 'number');
            }
            foreach (['gross_weight' => '毛重 (kg)', 'net_weight' => '净重 (kg)', 'length_cm' => '长度 (cm)', 'width_cm' => '宽度 (cm)', 'height_cm' => '高度 (cm)'] as $key => $label) {
                $fields[$key] = self::field($label, 'nullable|numeric|between:0,9999999999.9999|decimal:0,4', 'number');
            }
        }
        $fields['remark'] = self::field($title.'备注', 'nullable|string|max:2000', 'textarea');

        return $fields;
    }

    public static function filters(string $table): array
    {
        return match ($table) {
            'warehouse' => ['code', 'name', 'active', 'country'],
            'owner' => ['code', 'name', 'owner_type', 'active', 'country'],
            'zone' => ['warehouse_id', 'code', 'name', 'zone_type', 'active'],
            'location' => ['warehouse_id', 'zone_id', 'code', 'location_type', 'active'],
            'sku' => ['owner_id', 'sku_code', 'name', 'active', 'barcode'],
        };
    }
}
