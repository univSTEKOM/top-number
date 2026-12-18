<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\ContactCopyBatch;
use App\Models\CopyBatchEvent;
use App\Services\CopyAuditService;
use App\Services\CopyReservationReviewService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CopyReservationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:attention,unresolved,prepared,review,completed,cancelled,consumed,all'],
            'actor_id' => ['nullable', 'integer', 'min:1'], 'team_id' => ['nullable', 'integer', 'min:1'],
            'flagged' => ['nullable', 'boolean'],
        ]);
        $query = ContactCopyBatch::query();
        $status = $filters['status'] ?? 'attention';
        if ($status === 'attention') {
            $query->where(fn ($q) => $q->whereIn('status', ['prepared', 'review'])->orWhere('needs_review', true));
        } elseif ($status === 'unresolved') {
            $query->unresolved();
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }
        foreach (['actor_id', 'team_id'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['flagged'])) {
            $query->where('needs_review', true);
        }
        $window = now()->subMinutes(config('contact_copy.monitor_window_minutes'));

        return view('superadmin.copy-batches.index', [
            'batches' => $query->with('items')->withCount('events')->orderBy('created_at')->paginate(20)->withQueryString(),
            'signals' => CopyBatchEvent::where('occurred_at', '>=', $window)
                ->whereIn('event', ['prepared', 'copy_confirmed', 'prepare_replayed', 'attempt_replayed', 'clipboard_failed', 'cancelled', 'cancel_review_required', 'throttled', 'complete_rejected', 'cancel_rejected', 'uncertain_reservation_held'])
                ->select('actor_id', 'actor_name', 'event')->selectRaw('COUNT(*) as total')->groupBy('actor_id', 'actor_name', 'event')->get(),
        ]);
    }

    public function show(ContactCopyBatch $batch)
    {
        return view('superadmin.copy-batches.show', ['batch' => $batch->load(['items', 'attempts']), 'events' => $batch->events()->orderByDesc('id')->paginate(50)]);
    }

    public function resolve(Request $request, ContactCopyBatch $batch, CopyReservationReviewService $service)
    {
        try {
            $input = $request->validate([
                'action' => ['required', 'in:hold,resume,cancel,consume'],
                'reason' => ['required', 'string', 'min:10', 'max:2000'],
                'acknowledged' => ['accepted'],
            ]);
            $result = $service->resolve($request->user(), $batch->id, $input['action'], $input['reason']);
            if ($request->wantsJson()) {
                return response()->json(['ok' => true, 'status' => $result->status]);
            }

            return back()->with('success', 'Keputusan administratif tercatat. Penutupan konservatif tidak menambah target copy.');
        } catch (\Throwable $e) {
            app(CopyAuditService::class)->record($request->user(), 'admin_resolution_rejected', $batch, 'Keputusan ditolak', ['status' => $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 422]);
            throw $e;
        }
    }
}
