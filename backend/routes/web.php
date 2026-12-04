<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/');

Route::get('/{entry}', function (string $entry) {
    $index = public_path("build/{$entry}/index.html");
    abort_unless(is_file($index), 503, '请先在 frontend 目录执行 pnpm build。');

    return response()->file($index, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache',
    ]);
})->whereIn('entry', ['admin', 'pda']);

Route::prefix('api/v1')->group(base_path('routes/access.php'));
