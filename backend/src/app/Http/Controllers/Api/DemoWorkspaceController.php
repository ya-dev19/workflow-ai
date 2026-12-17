<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DemoWorkspaceSnapshot;
use Illuminate\Http\JsonResponse;

class DemoWorkspaceController extends Controller
{
    public function __invoke(DemoWorkspaceSnapshot $snapshot): JsonResponse
    {
        $data = config('app.demo_mode')
            ? ['mode' => 'demo', 'data' => $snapshot->get()]
            : ['mode' => 'normal'];

        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
