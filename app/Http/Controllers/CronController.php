<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Web cron for hosts without a usable cron (docs/operations.md section 3): an outside pinger
 * calls this URL every minute and it runs the scheduler once. The URL exists only while
 * CRON_TOKEN is set; a wrong token answers 404 like any unknown path. One run at a time.
 */
class CronController extends Controller
{
    public function __invoke(string $token): JsonResponse
    {
        $expected = (string) config('operations.scheduler.web_token');

        abort_if($expected === '' || ! hash_equals($expected, $token), 404);

        $lock = Cache::lock('web-cron', 55);

        if (! $lock->get()) {
            return response()->json(['ok' => true, 'ran' => false]);
        }

        try {
            // A web request has a short time limit: the queue drain must end well inside it.
            config(['operations.scheduler.drain_seconds' => (int) config('operations.scheduler.web_drain_seconds')]);
            Artisan::call('schedule:run');
        } finally {
            $lock->release();
        }

        return response()->json(['ok' => true, 'ran' => true]);
    }
}
