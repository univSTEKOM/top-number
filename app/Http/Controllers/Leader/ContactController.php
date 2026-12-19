<?php

namespace App\Http\Controllers\Leader;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\MarketingActivity;
use App\Models\User;
use App\Services\ContactFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        [$query, $filters, $uiFilters, $selectedSubLeaderId] = $this->filteredContacts($request);
        $subLeaders = $this->assistants($user)->withCount([
            'contactsEntered as contacts_entered_count' => function (Builder $q) use ($user, $filters, $uiFilters): void {
                $q->activeTeamStock($user);
                ContactFilter::applyDateFilter($q, $filters);
                ContactFilter::applyListFilters($q, $uiFilters, false);
            },
        ])->orderBy('name')->get();
        $monthly = MarketingActivity::where('team_id', $user->stockTeamId() ?? 0)
            ->where('is_contacted', true)->whereNotNull('occurred_at')
            ->selectRaw('SUBSTR(occurred_at, 1, 7) AS month_key')
            ->selectRaw('COUNT(CASE WHEN source = ? THEN 1 END) AS confirmed_count', ['clipboard_copy'])
            ->selectRaw('COUNT(CASE WHEN source = ? THEN 1 END) AS legacy_count', ['legacy_status'])
            ->groupBy('month_key')->orderBy('month_key')->toBase()->get()
            ->map(fn ($month) => [
                'label' => $month->month_key,
                'count' => (int) $month->confirmed_count,
                'legacy' => (int) $month->legacy_count,
            ]);

        return view('leader.contacts.index', [
            'contacts' => $query->with(['subLeader:id,name', 'inputBy:id,name', 'contactChannelHistories'])
                ->latest('contacts.created_at')->paginate($uiFilters['per_page'])->withQueryString(),
            'subLeaders' => $subLeaders,
            'cityOptions' => Contact::activeTeamStock($user)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            'filters' => $filters,
            'uiFilters' => $uiFilters,
            'selectedSubLeaderId' => $selectedSubLeaderId,
            'channelLabel' => $user->marketingChannelLabel(),
            'monthlyContactedData' => $monthly,
            'pendingBatches' => ContactCopyBatch::where('user_id', $user->id)->where('team_id', $user->stockTeamId() ?? 0)
                ->unresolved()->with('items')->orderBy('created_at')->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$query] = $this->filteredContacts($request);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Nama Perusahaan', 'Nomor', 'Kota', 'Input Oleh', 'Status Bersama', 'Tanggal Input'], escape: '');
            $query->with(['subLeader:id,name', 'inputBy:id,name', 'contactChannelHistories'])->orderBy('contacts.id')
                ->chunkById(200, function ($contacts) use ($handle): void {
                    foreach ($contacts as $contact) {
                        $safe = fn ($text) => preg_match('/^[=+@\-\t\r]/', (string) $text) ? "'".$text : $text;
                        fputcsv($handle, array_map($safe, [
                            $contact->contact_name, '****'.substr($contact->phone, -4), $contact->city,
                            $contact->inputBy?->name ?? $contact->subLeader?->name ?? '-',
                            $contact->stockStatusLabel(),
                            $contact->created_at->format('Y-m-d H:i:s'),
                        ]), escape: '');
                    }
                }, 'contacts.id', 'id');
            fclose($handle);
        }, 'rekap-kontak-tim-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function whatsapp(Contact $contact): RedirectResponse
    {
        $user = auth()->user();
        abort_unless(Contact::activeTeamStock($user)->whereKey($contact->id)->exists(), 404);
        abort_unless(MarketingActivity::where('original_contact_id', $contact->id)->where('team_id', $user->stockTeamId())
            ->where('user_id', $user->id)->where('source', 'clipboard_copy')->exists(), 409, 'Copy dan catat nomor terlebih dahulu.');

        return redirect()->away($contact->whatsapp_url);
    }

    /** Legacy URLs cannot bypass clipboard confirmation or reopen claimed stock. */
    public function updateStatus(Contact $contact, Request $request): JsonResponse
    {
        abort_unless(Contact::activeTeamStock($request->user())->whereKey($contact->id)->exists(), 404);

        return response()->json(['ok' => false, 'message' => 'Gunakan tombol copy. Status tercatat setelah clipboard berhasil dan tidak dapat direset.'], 409);
    }

    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $data = $request->validate(['contact_ids' => ['required', 'array', 'min:1', 'max:100'], 'contact_ids.*' => ['integer', 'distinct']]);
        abort_unless(Contact::activeTeamStock($request->user())->whereIn('contacts.id', $data['contact_ids'])->count() === count($data['contact_ids']), 404);

        return response()->json(['ok' => false, 'message' => 'Gunakan alur copy terkonfirmasi.'], 409);
    }

    private function filteredContacts(Request $request): array
    {
        $filters = ContactFilter::resolveDateFilter($request);
        $uiFilters = ContactFilter::resolveUiFilters($request);
        $selected = $request->integer('sub_leader_id') ?: null;
        if ($selected && ! $this->assistants($request->user())->whereKey($selected)->exists()) {
            $selected = null;
        }
        $query = Contact::activeTeamStock($request->user())->withSharedStatus();
        ContactFilter::applyDateFilter($query, $filters);
        ContactFilter::applyListFilters($query, $uiFilters, false);
        if ($selected) {
            $query->where('sub_leader_id', $selected);
        }

        return [$query, $filters, $uiFilters, $selected];
    }

    private function assistants(User $user): Builder
    {
        return User::where('role', User::ROLE_SUB_LEADER)->where(function (Builder $q) use ($user): void {
            if (! $user->stockTeamId()) {
                $q->whereRaw('1 = 0');

                return;
            }
            $q->whereHas('teams', fn ($q) => $q->where('teams.id', $user->stockTeamId()))
                ->orWhere(fn ($q) => $q->whereDoesntHave('teams')->where('team_id', $user->stockTeamId()))
                ->orWhereHas('contactsEntered', fn ($q) => $q->activeTeamStock($user));
        });
    }
}
