<?php

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WorkspaceAccess
{
    public const ROLES = ['operator', 'supervisor', 'owner_viewer'];

    public function availablePairs(): Builder
    {
        return DB::table('owner_warehouse as pair')
            ->join('owner', 'owner.id', '=', 'pair.owner_id')
            ->join('warehouse', 'warehouse.id', '=', 'pair.warehouse_id')
            ->where('owner.active', true)->where('warehouse.active', true)->where('pair.active', true)
            ->select('pair.owner_id', 'owner.name as owner_name', 'pair.warehouse_id', 'warehouse.name as warehouse_name')
            ->orderBy('warehouse.name')->orderBy('owner.name');
    }

    public function forUser(User $user, ?int $warehouse = null, ?int $owner = null): Collection
    {
        $query = $this->availablePairs();
        if ($warehouse !== null && $owner !== null) {
            $query->where('pair.warehouse_id', $warehouse)->where('pair.owner_id', $owner);
        }
        if (! $user->is_admin) {
            $query->join('operator_scope as grant', function ($join) {
                $join->on('grant.owner_id', '=', 'pair.owner_id')->on('grant.warehouse_id', '=', 'pair.warehouse_id');
            })->where('grant.user_id', $user->id)->addSelect('grant.role');
        }

        return $query->get()->groupBy(fn ($row) => "$row->warehouse_id/$row->owner_id")
            ->map(function ($rows) use ($user) {
                $pair = (array) $rows->first();
                unset($pair['role']);
                $roles = $user->is_admin ? ['admin'] : $rows->pluck('role')->sort()->values()->all();
                $supervises = $user->is_admin || in_array('supervisor', $roles, true);

                return $pair + [
                    'roles' => $roles,
                    'can_operate' => $supervises || in_array('operator', $roles, true),
                    'can_approve' => $supervises,
                ];
            })->values();
    }
}
