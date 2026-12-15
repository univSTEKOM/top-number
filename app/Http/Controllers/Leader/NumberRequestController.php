<?php

namespace App\Http\Controllers\Leader;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NumberRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();

        if ($user->isSpecialChannel()) {
            abort(403, 'Fitur permintaan nomor hanya tersedia untuk Marketing Utama Toploker.');
        }

        $requests = NumberRequest::with([
            'requester:id,name', 'requesterTeam:id,name', 'recipientTeam:id,name',
            'respondedBy:id,name', 'logs.actor:id,name',
        ])
            ->where(function (Builder $query) use ($user): void {
                $query->where('requester_id', $user->id);
                if ($user->team_id) {
                    $query->orWhere('requester_team_id', $user->team_id)
                        ->orWhere('recipient_team_id', $user->team_id);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $teams = Team::where('id', '!=', $user->team_id ?? 0)
            ->whereHas('leaders', fn (Builder $query) => $this->applyToplokerScope($query))
            ->orderBy('name')
            ->get();

        return view('leader.requests.index', [
            'requests' => $requests,
            'teams' => $teams,
            'pendingCount' => $user->team_id
                ? NumberRequest::where('recipient_team_id', $user->team_id)->where('status', NumberRequest::STATUS_PENDING)->count()
                : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = auth()->user();

        // Number requests only apply to Toploker channel
        if ($user->isSpecialChannel()) {
            return $this->errorResponse('Fitur permintaan nomor hanya tersedia untuk Marketing Utama Toploker.');
        }

        $validated = $request->validate([
            'recipient_team_id' => ['required', 'integer', 'exists:teams,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.User::TARGET_LEADER],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($user, $validated) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $user || ! $user->isLeader() || ! $user->isToploker() || ! $user->team_id) {
                return $this->errorResponse('Marketing Utama harus memiliki tim untuk meminta nomor.');
            }

            if (Contact::query()->activeToplokerTeam($user)->where('is_contacted', false)->exists()) {
                return $this->errorResponse('Hanya bisa meminta nomor apabila semua nomor tim sendiri sudah ditangani.');
            }

            $recipientTeam = Team::find($validated['recipient_team_id']);
            if (! $recipientTeam || (int) $recipientTeam->id === (int) $user->team_id
                || ! $this->applyToplokerScope($recipientTeam->leaders()->getQuery())->exists()) {
                return $this->errorResponse('Pilih tim lain yang memiliki Marketing Utama Toploker sebagai sumber nomor.');
            }

            $numberRequest = NumberRequest::create([
                'requester_id' => $user->id,
                'requester_team_id' => $user->team_id,
                'recipient_team_id' => $recipientTeam->id,
                'amount' => $validated['amount'],
                'message' => $validated['message'] ?? null,
                'status' => NumberRequest::STATUS_PENDING,
            ]);

            $numberRequest->logs()->create([
                'actor_id' => $user->id,
                'status' => NumberRequest::STATUS_PENDING,
                'note' => "{$user->name} dari tim {$user->team->name} meminta {$numberRequest->amount} nomor kepada tim {$recipientTeam->name}.",
            ]);

            return $this->successResponse('Permintaan nomor berhasil dikirim. Marketing Utama di tim tujuan dapat menyetujui permintaan.');
        });
    }

    public function approve(NumberRequest $numberRequest, Request $request): RedirectResponse|JsonResponse
    {
        $user = auth()->user();

        abort_unless($numberRequest->canRespond($user), 403);

        $responseMessage = $request->validate([
            'response_message' => ['nullable', 'string', 'max:500'],
        ])['response_message'] ?? null;

        return DB::transaction(function () use ($numberRequest, $user, $responseMessage) {
            $numberRequest = NumberRequest::whereKey($numberRequest->id)->lockForUpdate()->firstOrFail();
            $participants = User::whereIn('id', [$numberRequest->requester_id, $user->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $participants->get($user->id);
            abort_unless($actor && $numberRequest->canRespond($actor), 403);

            $requester = $participants->get($numberRequest->requester_id);
            if (! $requester || ! $requester->isLeader() || ! $requester->isToploker()
                || (int) $requester->team_id !== (int) $numberRequest->requester_team_id) {
                return $this->errorResponse('Tim pemohon tidak sesuai. Buat permintaan baru dengan tim saat ini.');
            }

            $transferIds = Contact::query()->activeToplokerTeam($actor)
                ->where('is_contacted', false)
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit($numberRequest->amount)
                ->lockForUpdate()
                ->pluck('id');

            if ($transferIds->count() < $numberRequest->amount) {
                return $this->errorResponse('Tidak cukup nomor tidak terhubung untuk dipindahkan.');
            }

            Contact::whereIn('id', $transferIds)
                ->update([
                    'team_id' => $numberRequest->requester_team_id,
                    'leader_id' => $numberRequest->requester_id,
                    'input_by' => DB::raw('COALESCE(input_by, sub_leader_id)'),
                    'sub_leader_id' => null,
                ]);

            $numberRequest->update([
                'status' => NumberRequest::STATUS_APPROVED,
                'response_message' => $responseMessage,
                'responded_by_id' => $actor->id,
                'responded_at' => now(),
            ]);

            $numberRequest->logs()->create([
                'actor_id' => $actor->id,
                'status' => NumberRequest::STATUS_APPROVED,
                'note' => "Permintaan {$requester->name} dari tim {$numberRequest->requesterTeam->name} kepada tim {$numberRequest->recipientTeam->name} disetujui oleh {$actor->name}. {$transferIds->count()} nomor dipindahkan.",
            ]);

            return $this->successResponse('Permintaan nomor disetujui dan nomor telah dipindahkan ke tim pemohon.');
        });
    }

    public function reject(NumberRequest $numberRequest, Request $request): RedirectResponse|JsonResponse
    {
        $user = auth()->user();

        abort_unless($numberRequest->canRespond($user), 403);

        $responseMessage = $request->validate([
            'response_message' => ['nullable', 'string', 'max:500'],
        ])['response_message'] ?? null;

        return DB::transaction(function () use ($numberRequest, $user, $responseMessage) {
            $numberRequest = NumberRequest::whereKey($numberRequest->id)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($numberRequest->canRespond($actor), 403);

            $numberRequest->update([
                'status' => NumberRequest::STATUS_REJECTED,
                'response_message' => $responseMessage,
                'responded_by_id' => $actor->id,
                'responded_at' => now(),
            ]);

            $numberRequest->logs()->create([
                'actor_id' => $actor->id,
                'status' => NumberRequest::STATUS_REJECTED,
                'note' => "Permintaan {$numberRequest->requester->name} dari tim {$numberRequest->requesterTeam->name} kepada tim {$numberRequest->recipientTeam->name} ditolak oleh {$actor->name}.",
            ]);

            return $this->successResponse('Permintaan nomor ditolak.');
        });
    }

    private function applyToplokerScope(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('marketing_channel', User::MARKETING_CHANNEL_TOPLOKER)->orWhereNull('marketing_channel'));
    }

    private function successResponse(string $message): RedirectResponse|JsonResponse
    {
        if (request()->wantsJson()) {
            return response()->json(['message' => $message], 200);
        }

        return back()->with('success', $message);
    }

    private function errorResponse(string $message): RedirectResponse|JsonResponse
    {
        if (request()->wantsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return back()->withErrors(['request' => $message]);
    }
}
