<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

final class StatusController
{
    public function __invoke(string $surface): JsonResponse
    {
        return response()->json(['service' => 'qinghe-wms', 'surface' => $surface, 'status' => 'ok'])
            ->header('Cache-Control', 'no-store');
    }
}
