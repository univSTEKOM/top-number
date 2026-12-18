<?php

namespace App\Http\Controllers\Leader;

use App\Http\Controllers\Controller;
use App\Models\ContactCopyBatch;
use App\Services\ContactCopyService;
use App\Services\CopyAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ContactCopyController extends Controller
{
    public function state(Request $request, string $batch, ContactCopyService $service): JsonResponse
    {
        $record = ContactCopyBatch::whereKey($batch)->where('user_id', $request->user()->id)->first();
        if (! $record) {
            return response()->json(['ok' => false, 'code' => 'copy_batch_missing', 'message' => 'Batch copy tidak ditemukan.'], 404);
        }
        if (in_array($record->status, ['prepared', 'review'], true)) {
            $service->authorizeBatch($request->user(), $record);
        }

        // Terminal recovery must survive an account reassignment. Never return phones.
        return response()->json([
            'ok' => true, 'batch_id' => $record->id, 'status' => $record->status,
            'contact_ids' => $record->items()->pluck('original_contact_id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    public function prepare(Request $request, ContactCopyService $service): JsonResponse
    {
        return $this->perform($request, 'prepare', null, function () use ($request, $service) {
            $input = $request->validate([
                'request_id' => ['required', 'uuid'],
                'contact_ids' => ['required', 'array', 'min:1', 'max:100'],
                'contact_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ]);

            return $this->payload($service->prepare($request->user(), $input['request_id'], array_map('intval', $input['contact_ids'])));
        });
    }

    public function start(Request $request, string $batch, ContactCopyService $service): JsonResponse
    {
        return $this->perform($request, 'attempt_start', $batch, function () use ($request, $batch, $service) {
            $input = $request->validate(['attempt_id' => ['required', 'uuid'], 'recovery' => ['sometimes', 'boolean']]);
            $result = $service->startAttempt($request->user(), $batch, $input['attempt_id'], (bool) ($input['recovery'] ?? false));

            return $this->payload($result['batch']) + [
                'attempt_id' => $result['attempt']->id, 'attempt_status' => $result['attempt']->status,
                'can_write' => $result['can_write'],
            ];
        });
    }

    public function failed(Request $request, string $batch, ContactCopyService $service): JsonResponse
    {
        return $this->perform($request, 'attempt_failed', $batch, function () use ($request, $batch, $service) {
            $input = $request->validate(['attempt_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500']]);

            return $this->payload($service->failAttempt($request->user(), $batch, $input['attempt_id'], $input['reason']));
        });
    }

    public function complete(Request $request, string $batch, ContactCopyService $service): JsonResponse
    {
        return $this->perform($request, 'complete', $batch, function () use ($request, $batch, $service) {
            $input = $request->validate([
                'copied_at' => ['required', 'date', 'regex:/(Z|[+-]\d{2}:\d{2})$/'],
                'attempt_id' => ['required', 'uuid'],
                'timing' => ['sometimes', 'array:method,round_trip_ms,server_processing_ms,elapsed_after_response_ms,uncertainty_ms'],
                'timing.method' => ['required_with:timing', 'in:server_midpoint_monotonic'],
                'timing.round_trip_ms' => ['required_with:timing', 'numeric', 'min:0', 'max:600000'],
                'timing.server_processing_ms' => ['sometimes', 'numeric', 'min:0', 'max:600000'],
                'timing.elapsed_after_response_ms' => ['required_with:timing', 'numeric', 'min:0', 'max:2678400000'],
                'timing.uncertainty_ms' => ['required_with:timing', 'numeric', 'min:1', 'max:300001'],
            ]);

            return $this->payload($service->complete($request->user(), $batch, $input['copied_at'], $input['attempt_id'], $input['timing'] ?? null));
        });
    }

    public function cancel(Request $request, string $batch, ContactCopyService $service): JsonResponse
    {
        return $this->perform($request, 'cancel', $batch, function () use ($request, $batch, $service) {
            $input = $request->validate(['reason' => ['sometimes', 'string', 'min:3', 'max:500']]);

            return $this->payload($service->cancel($request->user(), $batch, $input['reason'] ?? 'Pembatalan sebelum clipboard dimulai.'));
        });
    }

    private function perform(Request $request, string $action, ?string $batch, callable $operation): JsonResponse
    {
        $request->attributes->set('copy_processing_started_ns', hrtime(true));
        try {
            return response()->json($operation());
        } catch (\Throwable $e) {
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : ($e instanceof ValidationException ? 422 : 500);
            app(CopyAuditService::class)->rejected($request->user(), $action.'_rejected', $batch, 'HTTP '.$status, ['status' => $status]);
            throw $e;
        }
    }

    private function payload(ContactCopyBatch $batch): array
    {
        return [
            'ok' => true, 'batch_id' => $batch->id, 'status' => $batch->status,
            'clipboard_uncertain' => $batch->clipboard_uncertain, 'needs_review' => $batch->needs_review,
            'copied_at' => $batch->copied_at?->toIso8601String(), 'server_time' => now()->toISOString(),
            'server_processing_ms' => max(0, (hrtime(true) - request()->attributes->get('copy_processing_started_ns', hrtime(true))) / 1e6),
            'contact_ids' => $batch->items->pluck('original_contact_id')->map(fn ($id) => (int) $id)->all(),
            'text' => $batch->status === 'prepared' ? $batch->items->map(fn ($item) => implode("\t", [
                str_replace(["\r", "\n", "\t"], ' ', $item->contact_name ?? '-'), $item->phone,
                str_replace(["\r", "\n", "\t"], ' ', $item->city ?? '-'),
            ]))->implode("\n") : null,
        ];
    }
}
