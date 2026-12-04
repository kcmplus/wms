<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\MasterData\Catalog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    private string $base = '/api/v1/master/';

    private bool $transaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Use a migrated PostgreSQL test database.');
        }
        DB::beginTransaction();
        $this->transaction = true;
    }

    protected function tearDown(): void
    {
        if ($this->transaction) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function login(bool $admin = true): void
    {
        $user = User::factory()->create(['is_admin' => $admin])->refresh();
        $this->actingAs($user)->withSession(['staff_revision' => $user->access_revision]);
    }

    private function form(string $kind, array $data): array
    {
        foreach (Catalog::fields(Catalog::TABLES[$kind]) as $key => $field) {
            $data[$key] ??= $field['default'] ?? null;
        }

        return $data;
    }

    private function create(string $kind, array $data): int
    {
        return $this->postJson($this->base.$kind, $this->form($kind, $data))->assertCreated()->json('id');
    }

    public function test_only_admin_can_browse_and_change_master_data(): void
    {
        $this->getJson($this->base.'customers')->assertUnauthorized();
        $this->login(false);
        foreach (array_keys(Catalog::TABLES) as $kind) {
            $this->getJson($this->base.$kind.'/schema')->assertForbidden();
            $this->getJson($this->base.$kind)->assertForbidden();
            $this->postJson($this->base.$kind)->assertForbidden();
            $this->patchJson($this->base.$kind.'/1/status')->assertForbidden();
            $this->putJson($this->base.$kind.'/1')->assertForbidden();
        }
    }

    public function test_warehouse_zone_location_staging_and_safe_status_transitions(): void
    {
        $this->login();
        $wh = $this->form('warehouses', ['code' => 'WH', 'name' => '广州仓']);
        $wid = $this->create('warehouses', $wh);
        $other = $this->create('warehouses', array_merge($wh, ['code' => 'OTHER']));
        $zone = $this->create('zones', ['warehouse_id' => $wid, 'code' => 'Z1', 'name' => '暂存区', 'zone_type' => 'staging']);
        $loc = $this->form('locations', ['warehouse_id' => $wid, 'zone_id' => $zone, 'code' => 'IN', 'purpose' => 'receiving', 'location_type' => 'staging']);
        $this->postJson($this->base.'locations', array_merge($loc, ['warehouse_id' => $other]))->assertUnprocessable();
        $lid = $this->create('locations', $loc);
        $wh['receiving_location_id'] = $lid;
        $wh['revision'] = 1;
        $this->putJson($this->base."warehouses/$other", array_merge($wh, ['code' => 'OTHER']))->assertUnprocessable();
        $this->putJson($this->base."warehouses/$wid", $wh)->assertOk();
        $this->putJson($this->base."warehouses/$wid", $wh)->assertConflict();
        $this->getJson($this->base.'warehouses?code=WH')->assertJsonPath('data.0.receiving_location_id', $lid);
        $disable = ['revision' => 1, 'active' => false];
        $this->patchJson($this->base."locations/$lid/status", $disable)->assertConflict();
        $this->patchJson($this->base."zones/$zone/status", $disable)->assertConflict();
        $this->putJson($this->base."warehouses/$wid", array_merge($wh, ['revision' => 2, 'receiving_location_id' => null]))->assertOk();
        $this->patchJson($this->base."locations/$lid/status", $disable)->assertNoContent();
        $this->patchJson($this->base."zones/$zone/status", $disable)->assertNoContent();
        $this->patchJson($this->base."locations/$lid/status", ['revision' => 2, 'active' => true])->assertConflict();
        $this->getJson($this->base."locations?warehouse_id=$wid&active=0")->assertJsonPath('data.0.id', $lid);
    }

    public function test_stock_and_open_inbound_block_deactivation_without_blocking_closed_history(): void
    {
        $this->login();
        $warehouse = $this->create('warehouses', ['name' => '广州仓', 'code' => 'GZ']);
        $owner = $this->create('customers', ['name' => '青禾', 'code' => 'QH']);
        $zone = $this->create('zones', ['warehouse_id' => $warehouse, 'name' => '存储区', 'code' => 'Z']);
        $location = $this->create('locations', ['warehouse_id' => $warehouse, 'zone_id' => $zone, 'code' => 'A1']);
        $sku = $this->create('skus', ['owner_id' => $owner, 'sku_code' => 'RICE', 'name' => '大米', 'base_unit_code' => 'BAG']);
        $pair = ['owner_id' => $owner, 'warehouse_id' => $warehouse];
        $scope = $pair + ['sku_id' => $sku];
        DB::table('owner_warehouse')->insert($pair);
        DB::table('stock_scope')->insert($scope);
        $balance = DB::table('stock_balance')->insertGetId($scope + ['location_id' => $location, 'quality' => 'good', 'on_hand_qty' => 10]);
        $disable = ['revision' => 1, 'active' => false];
        $this->patchJson($this->base."locations/$location/status", $disable)->assertConflict();
        $this->patchJson($this->base."skus/$sku/status", $disable)->assertConflict();
        DB::table('stock_balance')->where('id', $balance)->update(['on_hand_qty' => 0]);
        $order = DB::table('inbound_order')->insertGetId($pair + ['inbound_no' => 'IB-01', 'business_type' => 'purchase']);
        DB::table('inbound_line')->insert($scope + ['inbound_id' => $order, 'line_no' => 1, 'unit_code' => 'BAG', 'notified_qty' => 10, 'unit_factor' => 1]);
        $this->patchJson($this->base."skus/$sku/status", $disable)->assertConflict();
        DB::table('inbound_order')->where('id', $order)->update(['status' => 'closed']);
        $this->patchJson($this->base."skus/$sku/status", $disable)->assertNoContent();
        $this->assertDatabaseHas('inbound_line', ['inbound_id' => $order, 'sku_id' => $sku]);
    }

    public function test_sku_barcode_is_owner_scoped_and_failed_writes_roll_back(): void
    {
        $this->login();
        $owner = $this->create('customers', ['code' => 'QHSU', 'name' => '青穗']);
        $other = $this->create('customers', ['code' => 'OTHER', 'name' => '其他货主']);
        $form = $this->form('skus', ['owner_id' => $owner, 'sku_code' => 'RICE', 'name' => '五常大米 5kg', 'base_unit_code' => 'BAG', 'barcode' => '0012345678901']);
        $this->postJson($this->base.'skus', array_merge($form, ['expiry_tracked' => true, 'shelf_life_days' => 365]))->assertUnprocessable();
        $id = $this->create('skus', $form);
        $this->assertDatabaseHas('sku_unit', ['sku_id' => $id, 'unit_code' => 'BAG', 'factor' => 1]);
        $this->create('skus', array_merge($form, ['owner_id' => $other]));
        $this->postJson($this->base.'skus', array_merge($form, ['sku_code' => 'OTHER']))->assertConflict();
        $this->assertDatabaseMissing('sku', ['owner_id' => $owner, 'sku_code' => 'OTHER']);
        $this->getJson($this->base."skus?barcode=0012345678901&owner_id=$owner")->assertJsonPath('total', 1)->assertJsonPath('data.0.barcode', '0012345678901');
        $this->putJson($this->base."skus/$id", array_merge($form, ['revision' => 1, 'barcode' => '000099']))->assertOk();
        $this->assertDatabaseHas('sku_barcode', ['sku_id' => $id, 'barcode' => '0012345678901', 'active' => false]);
        $this->patchJson($this->base."skus/$id/status", ['active' => false, 'revision' => 2])->assertNoContent();
        $this->patchJson($this->base."customers/$owner/status", ['active' => false, 'revision' => 1])->assertNoContent();
        $this->postJson($this->base.'skus',array_merge($form,['sku_code' => 'NEW']))->assertUnprocessable();
    }
}
