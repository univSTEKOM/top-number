<?php

namespace App\Http\Controllers\Leader;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\MarketingActivity;
use App\Services\ActivitySummaryService;
use App\Services\ContactFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        [$query, $filters, $uiFilters, $selectedSubLeaderId] = ContactFilter::leaderStock($request);

        return view('leader.contacts.index', [
            'contacts' => $query->with(['subLeader:id,name', 'inputBy:id,name', 'contactChannelHistories'])
                ->latest('contacts.created_at')->paginate($uiFilters['per_page'])->withQueryString(),
            'subLeaders' => ContactFilter::stockAssistantOptions($user, $filters, $uiFilters),
            'cityOptions' => Contact::activeTeamStock($user)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            'filters' => $filters,
            'uiFilters' => $uiFilters,
            'selectedSubLeaderId' => $selectedSubLeaderId,
            'channelLabel' => $user->marketingChannelLabel(),
            'monthlyContactedData' => app(ActivitySummaryService::class)->teamByMonth($user->stockTeamId() ?? 0),
            'pendingBatches' => ContactCopyBatch::pendingForLeader($user)->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$query] = ContactFilter::leaderStock($request);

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
        abort_unless(MarketingActivity::clipboardByLeader($user)->where('original_contact_id', $contact->id)->exists(),
            409, 'Copy dan catat nomor terlebih dahulu.');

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
}
