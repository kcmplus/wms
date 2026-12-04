<?php

use App\Http\Controllers\Staff\AccountController;
use App\Http\Controllers\Staff\ScopeController;
use App\Http\Controllers\Staff\SessionController;
use App\Http\Middleware\StaffSession;
use Illuminate\Support\Facades\Route;

Route::post('login', [SessionController::class, 'login'])->middleware('throttle:10,1');
Route::middleware(StaffSession::class)->group(function () {
    Route::get('session', [SessionController::class, 'show']);
    Route::post('logout', [SessionController::class, 'logout']);
    Route::get('warehouses/{warehouse}/owners/{owner}/workspace', [SessionController::class, 'workspace'])
        ->whereNumber(['warehouse', 'owner']);
    Route::middleware('can:manage-staff')->group(function () {
        Route::post('scope-pairs', [ScopeController::class, 'store']);
        Route::get('accounts', [AccountController::class, 'index']);
        Route::post('accounts', [AccountController::class, 'save']);
        Route::put('accounts/{id}', [AccountController::class, 'save'])->whereNumber('id');
    });
});
