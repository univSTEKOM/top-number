<?php

namespace App\Http\Controllers;

use App\Services\ActivitySummaryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingActivityController extends Controller
{
    public function index(Request $request): View
    {
        return view('activities.index', [
            'activities' => app(ActivitySummaryService::class)->reportQuery($request)->orderByDesc('occurred_at')->orderByDesc('id')->paginate(50)->withQueryString(),
            'isAdmin' => $request->user()->isSuperAdmin(),
            'summaries' => app(ActivitySummaryService::class)->byAssignment(app(ActivitySummaryService::class)->reportQuery($request)->confirmedCopies()),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = app(ActivitySummaryService::class)->reportQuery($request);

        return response()->streamDownload(function () use ($query, $request): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Tim ID', 'Marketing Utama (snapshot)', 'Channel', 'Nomor', 'Sumber', 'Status Tercatat', 'Waktu', 'Pelaku ID snapshot', 'Identitas historis'], escape: '');
            $query->orderBy('id')->chunkById(200, function ($activities) use ($handle, $request): void {
                foreach ($activities as $a) {
                    $phone = $a->visiblePhoneFor($request->user());
                    $row = [$a->team_id, $a->actor_name, $a->marketing_channel, $phone, $a->source, $a->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi', $a->occurred_at?->format('Y-m-d H:i:s'), $a->actor_id,
                        $a->actor_id !== null ? 'actor:'.$a->actor_id : ($a->user_id !== null ? 'actor:'.$a->user_id : 'activity:'.$a->id)];
                    fputcsv($handle, array_map(fn ($text) => preg_match('/^[=+@\-\t\r]/', (string) $text) ? "'".$text : $text, $row), escape: '');
                }
            });
            fclose($handle);
        }, 'aktivitas-marketing.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
