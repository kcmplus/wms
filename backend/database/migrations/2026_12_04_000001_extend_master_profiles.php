<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FIELDS = [
        'warehouse' => ['currency', 'unit_system', 'country', 'region', 'city', 'district', 'address2', 'postal_code', 'contact_email'],
        'owner' => ['address', 'country', 'region', 'city', 'district', 'address2', 'postal_code', 'contact_email'],
        'zone' => ['zone_type', 'mix_sku', 'mix_lot', 'mix_quality', 'allow_battery'],
        'location' => ['location_type', 'putaway_sequence', 'pick_sequence', 'rack_row', 'rack_column', 'rack_level', 'fit_small', 'fit_large', 'fit_irregular', 'lot_policy'],
        'sku' => ['english_name', 'specification', 'product_form', 'has_battery', 'sn_tracked', 'receipt_days', 'near_expiry_days', 'expired_days', 'gross_weight', 'net_weight', 'length_cm', 'width_cm', 'height_cm'],
    ];

    public function up(): void
    {
        foreach (self::FIELDS as $name => $fields) {
            Schema::table($name, function (Blueprint $t) use ($fields) {
                $t->integer('revision')->default(1);
                $t->text('remark')->nullable();
                $t->timestampTz('updated_at')->nullable();
                $t->foreignId('updated_by')->nullable()->constrained('users');
                foreach ($fields as $field) {
                    match ($field) {
                        'mix_sku', 'mix_lot', 'mix_quality', 'allow_battery', 'fit_small', 'fit_large', 'fit_irregular', 'has_battery', 'sn_tracked' => $t->boolean($field)->default(false),
                        'receipt_days', 'near_expiry_days', 'expired_days', 'putaway_sequence', 'pick_sequence' => $t->integer($field)->nullable(),
                        'gross_weight', 'net_weight', 'length_cm', 'width_cm', 'height_cm' => $t->decimal($field, 14, 4)->nullable(),
                        'currency' => $t->string($field)->default('CNY'),
                        'unit_system' => $t->string($field)->default('metric'),
                        'lot_policy' => $t->string($field)->default('inherit'),
                        'zone_type' => $t->string($field)->default('storage'),
                        'product_form' => $t->string($field)->default('small'),
                        default => $t->string($field)->nullable(),
                    };
                }
            });
        }
        DB::statement("UPDATE location SET location_type = CASE WHEN purpose = 'storage' THEN 'storage' ELSE 'staging' END");
        Schema::table('sku_barcode', fn (Blueprint $t) => $t->boolean('is_primary')->default(false));
        DB::statement('UPDATE sku_barcode SET is_primary = true WHERE id IN (SELECT min(b.id) FROM sku_barcode b JOIN sku s ON s.id=b.sku_id AND s.base_unit_code=b.unit_code WHERE b.active GROUP BY b.sku_id)');
        DB::statement('CREATE UNIQUE INDEX sku_primary_barcode ON sku_barcode(sku_id) WHERE active AND is_primary');
    }

    public function down(): void
    {
        Schema::table('sku_barcode', fn (Blueprint $t) => $t->dropColumn('is_primary'));
        foreach (self::FIELDS as $name => $fields) {
            Schema::table($name, fn (Blueprint $t) => $t->dropColumn([...$fields, 'remark', 'updated_at', 'updated_by', 'revision']));
        }
    }
};
