<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class StaffAccessTest extends TestCase
{
    private bool $transaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Use a migrated PostgreSQL test database for the WMS scope tables.');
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

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['staff_revision' => $user->access_revision]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['is_admin' => true])->refresh();
        $this->signIn($admin);

        return $admin;
    }

    private function pair(string $suffix): array
    {
        $owner = DB::table('owner')->insertGetId(['name' => $suffix, 'code' => "o-$suffix"]);
        $warehouse = DB::table('warehouse')->insertGetId(['name' => $suffix, 'code' => "w-$suffix"]);
        DB::table('owner_warehouse')->insert(['owner_id' => $owner, 'warehouse_id' => $warehouse]);

        return ['owner_id' => $owner, 'warehouse_id' => $warehouse];
    }

    public function test_login_logout_and_protected_endpoints(): void
    {
        $this->getJson('/api/v1/accounts')->assertUnauthorized();
        $this->getJson('/api/v1/session')->assertUnauthorized();
        $user = User::factory()->create(['password' => 'testing-only-secret']);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnauthorized();
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'testing-only-secret'])->assertNoContent();
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->getJson('/api/v1/accounts')->assertForbidden();
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_roles_are_checked_against_each_exact_owner_and_warehouse(): void
    {
        $user = User::factory()->create()->refresh();
        $this->signIn($user);
        $view = $this->pair('view');
        $work = $this->pair('work');
        $approve = $this->pair('approve');
        foreach ([[$view, 'owner_viewer'], [$work, 'operator'], [$approve, 'supervisor']] as [$pair,$role]) {
            DB::table('operator_scope')->insert($pair + ['user_id' => $user->id, 'role' => $role]);
        }
        DB::table('owner_warehouse')->insert(['owner_id' => $work['owner_id'], 'warehouse_id' => $view['warehouse_id']]);
        $this->getJson("/api/v1/warehouses/{$view['warehouse_id']}/owners/{$work['owner_id']}/workspace")->assertForbidden();
        $this->getJson("/api/v1/warehouses/{$view['warehouse_id']}/owners/{$view['owner_id']}/workspace")
            ->assertOk()->assertJsonPath('can_operate', false);
        $gate = Gate::forUser($user);
        foreach ([[$view, false, false], [$work, true, false], [$approve, true, true]] as [$pair,$canWork,$canApprove]) {
            $params = [$pair['warehouse_id'], $pair['owner_id']];
            $this->assertSame($canWork, $gate->allows('warehouse-operate', $params));
            $this->assertSame($canApprove, $gate->allows('warehouse-approve', $params));
        }
        DB::table('warehouse')->where('id', $work['warehouse_id'])->update(['active' => false]);
        $this->getJson("/api/v1/warehouses/{$work['warehouse_id']}/owners/{$work['owner_id']}/workspace")->assertForbidden();
        $this->postJson('/api/v1/scope-pairs')->assertForbidden();
    }

    public function test_staff_changes_are_atomic_and_old_sessions_expire(): void
    {
        $admin = $this->admin();
        $pair = $this->pair('managed');
        $body = ['email' => 'worker@example.test', 'name' => '仓管员', 'password' => 'test-pw-new1',
            'active' => true, 'grants' => [$pair + ['role' => 'operator']], 'is_admin' => true];
        $id = $this->postJson('/api/v1/accounts', $body)->assertCreated()->json('id');
        $user = User::findOrFail($id);
        $this->assertFalse($user->is_admin);
        unset($body['password']);
        $body['access_revision'] = $user->access_revision;
        $oldRevision = $user->access_revision;
        $invalid = $body;
        $invalid['grants'][] = ['owner_id' => 999999999, 'warehouse_id' => $pair['warehouse_id'], 'role' => 'operator'];
        $this->putJson("/api/v1/accounts/$id", $invalid)->assertUnprocessable();
        $this->assertSame($oldRevision, $user->refresh()->access_revision);
        $this->assertDatabaseHas('operator_scope', $pair + ['user_id' => $id]);
        $body['grants'] = [];
        $this->putJson("/api/v1/accounts/$id", $body)->assertOk();
        $this->putJson("/api/v1/accounts/$id", $body)->assertConflict();
        $this->actingAs($user->refresh())->withSession(['staff_revision' => $oldRevision]);
        $this->getJson('/api/v1/session')->assertUnauthorized();
        $this->signIn($admin);
        $body['access_revision'] = $user->access_revision;
        $body['active'] = false;
        $this->putJson("/api/v1/accounts/$id", $body)->assertOk();
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->postJson('/api/v1/login', ['email' => $body['email'], 'password' => 'test-pw-new1'])->assertUnauthorized();
    }

    public function test_scope_registration_reuses_existing_master_records(): void
    {
        $this->admin();
        $scope = ['owner_code' => 'A', 'owner_name' => '青穗', 'warehouse_code' => 'ACL-SCOPE-TEST', 'warehouse_name' => '广州'];
        $this->postJson('/api/v1/scope-pairs', $scope)->assertNoContent();
        $this->postJson('/api/v1/scope-pairs', $scope)->assertNoContent();
        $this->getJson('/api/v1/session')->assertJsonFragment(['owner_name' => '青穗', 'warehouse_name' => '广州']);
        $scope['owner_name'] = '另一个货主';
        $this->postJson('/api/v1/scope-pairs', $scope)->assertConflict();
        $this->assertDatabaseHas('owner', ['code' => 'A', 'name' => '青穗']);
    }
}
