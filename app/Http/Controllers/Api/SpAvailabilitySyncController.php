<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SpAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Called by an external cron (cron-job.org, every ~10 minutes): refreshes SP consultants' free times
 * from the IMIN bot. Guarded by SP_CRON_TOKEN, sent as the X-Cron-Token header (or ?token=).
 * Each call stays well inside cron-job.org's 30-second request limit.
 */
class SpAvailabilitySyncController extends Controller
{
    public function __invoke(Request $request, SpAvailability $availability): JsonResponse
    {
        $token = (string) config('services.imin_bot.cron_token');
        $given = (string) ($request->header('X-Cron-Token') ?: $request->query('token', ''));

        if ($token === '' || !hash_equals($token, $given)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        @set_time_limit(60);

        return response()->json(['ok' => true] + $availability->runCron());
    }
}
