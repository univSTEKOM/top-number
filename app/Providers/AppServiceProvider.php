<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\ContactHistory;
use App\Models\CopyBatchEvent;
use App\Models\MarketingActivity;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\ContactCopyBatchPolicy;
use App\Policies\ContactHistoryPolicy;
use App\Policies\ContactPolicy;
use App\Policies\CopyBatchEventPolicy;
use App\Policies\MarketingActivityPolicy;
use App\Policies\NumberRequestPolicy;
use App\Policies\TeamPolicy;
use App\Policies\UserPolicy;
use App\Services\CopyAuditService;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as FilamentLogoutResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FilamentLogoutResponse::class, fn () => new class implements FilamentLogoutResponse
        {
            public function toResponse($request)
            {
                return redirect()->route('login');
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Team::class, TeamPolicy::class);
        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(ContactHistory::class, ContactHistoryPolicy::class);
        Gate::policy(MarketingActivity::class, MarketingActivityPolicy::class);
        Gate::policy(NumberRequest::class, NumberRequestPolicy::class);
        Gate::policy(ContactCopyBatch::class, ContactCopyBatchPolicy::class);
        Gate::policy(CopyBatchEvent::class, CopyBatchEventPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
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
