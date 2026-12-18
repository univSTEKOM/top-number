<?php

namespace App\Providers;

use App\Models\ContactCopyBatch;
use App\Services\CopyAuditService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (['prepare', 'attempt', 'complete', 'cancel', 'admin'] as $action) {
            RateLimiter::for('copy-'.$action, function (Request $request) use ($action) {
                return Limit::perMinute(config('contact_copy.'.$action.'_per_minute'))
                    ->by((string) ($request->user()?->id ?? $request->ip()))
                    ->response(function ($request, array $headers) use ($action) {
                        if ($request->user()) {
                            $batch = $request->route('batch');
                            $batchId = $batch instanceof ContactCopyBatch ? $batch->id : $batch;
                            app(CopyAuditService::class)->rejected($request->user(), 'throttled', $batchId, 'Rate limit '.$action, ['action' => $action]);
                        }

                        return response()->json(['ok' => false, 'message' => 'Terlalu banyak percobaan. Reservasi tetap aman; coba lagi setelah jeda.'], 429, $headers);
                    });
            });
        }
    }
}
