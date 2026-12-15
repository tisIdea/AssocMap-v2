<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConnectionStatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            // A read-only query checks connectivity without accessing user data.
            DB::select('select 1');

            return response()->json(['available' => true])->header('Cache-Control', 'no-store');
        } catch (Throwable) {
            return response()->json(['available' => false], 503)->header('Cache-Control', 'no-store');
        }
    }
}
