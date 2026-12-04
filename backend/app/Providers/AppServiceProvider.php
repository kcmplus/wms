<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Access\WorkspaceAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('manage-master', fn (User $user) => $user->active && $user->is_admin);
        Gate::define('manage-staff', fn (User $user) => $user->active && $user->is_admin);
        foreach (['warehouse-operate' => 'can_operate', 'warehouse-approve' => 'can_approve'] as $ability => $flag) {
            Gate::define($ability, function (User $user, int $warehouse, int $owner) use ($flag) {
                $scope = app(WorkspaceAccess::class)->forUser($user, $warehouse, $owner)->first();

                return $user->active && ($scope[$flag] ?? false);
            });
        }
    }
}
