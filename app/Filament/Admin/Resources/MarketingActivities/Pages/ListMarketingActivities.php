<?php

namespace App\Filament\Admin\Resources\MarketingActivities\Pages;

use App\Filament\Admin\Resources\MarketingActivities\MarketingActivityResource;
use App\Models\MarketingActivity;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListMarketingActivities extends ListRecords
{
    protected static string $resource = MarketingActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportActivities')
                ->label('Export Aktivitas CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->authorize(fn (): bool => MarketingActivityResource::canViewAny())
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(MarketingActivityResource::canViewAny(), 403);

        $query = $this->getFilteredTableQuery()->clone();

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Tim ID',
                'Marketing Utama (snapshot)',
                'Channel',
                'Nomor',
                'Sumber',
                'Status Tercatat',
                'Waktu',
                'Pelaku ID snapshot',
                'Identitas historis',
            ], escape: '');

            $query->reorder('id', 'asc')->chunkById(200, function ($activities) use ($handle): void {
                foreach ($activities as $a) {
                    /** @var MarketingActivity $a */
                    $row = [
                        $a->team_id,
                        $a->actor_name,
                        $a->marketing_channel,
                        $a->phone,
                        $a->source,
                        $a->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi',
                        $a->occurred_at?->format('Y-m-d H:i:s'),
                        $a->actor_id,
                        $a->actor_id !== null
                            ? 'actor:'.$a->actor_id
                            : ($a->user_id !== null ? 'actor:'.$a->user_id : 'activity:'.$a->id),
                    ];
                    fputcsv($handle, array_map(
                        fn ($text) => preg_match('/^[=+@\-\t\r]/', (string) $text) ? "'".$text : $text,
                        $row
                    ), escape: '');
                }
            });

            fclose($handle);
        }, 'aktivitas-marketing.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
