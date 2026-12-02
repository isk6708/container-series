<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * /readyz is used by the Kubernetes readiness probe.
 * It returns 200 only when the database answers, so a pod without a
 * working DB connection is taken out of the Service automatically.
 * (Laravel's built-in /up is used for the liveness probe.)
 */
class HealthController extends Controller
{
    public function ready(): JsonResponse
    {
        try {
            DB::select('select 1');

            return response()->json([
                'status' => 'ok',
                'db' => config('database.default'),
                'pod' => gethostname(),
                'version' => config('todo.version'),
            ]);
        } catch (Throwable $e) {
            return response()->json(['status' => 'db-down', 'pod' => gethostname()], 503);
        }
    }
}
