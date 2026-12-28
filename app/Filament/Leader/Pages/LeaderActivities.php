<?php

namespace App\Filament\Leader\Pages;

use App\Models\MarketingActivity;
use App\Models\User;
use App\Services\ActivitySummaryService;
use App\Services\DashboardRecapService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class LeaderActivities extends LeaderPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'aktivitas';

    protected static ?string $title = 'Aktivitas & Performa';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.leader.pages.activities';

    private const SOURCES = [
        'clipboard_copy' => 'Nomor berhasil disalin',
        'legacy_status' => 'Status kontak sebelumnya',
        'administrative_hold' => 'Penutupan administratif (tanpa kredit target)',
    ];

    #[Locked]
    public array $filters = [];

    public function mount(): void
    {
        $this->filters = app(ActivitySummaryService::class)->reportFilters(request());
    }

    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [static::getRouteName(), LeaderAssistantInputs::getRouteName()];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->activityQuery()
                ->with(['batch' => fn ($query) => $query->where('user_id', $this->leader()->id)
                    ->where('team_id', $this->leader()->stockTeamId())->withCount('items')])
                ->orderByDesc('occurred_at')->orderByDesc('id'))
            ->heading('Riwayat aktivitas tim')
            ->paginationPageOptions([20, 50, 100])
            ->defaultPaginationPageOption(50)
            ->emptyStateHeading('Belum ada aktivitas untuk filter ini')
            ->columns([
                TextColumn::make('occurred_at')->label('Waktu aktivitas')->dateTime('d M Y H:i:s')->placeholder('Waktu tidak diketahui'),
                TextColumn::make('actor')->label('Pelaku (snapshot)')->state(fn (MarketingActivity $record) => $record->actorLabel())->wrap(),
                TextColumn::make('team_id')->label('Tim ID'),
                TextColumn::make('marketing_channel')->label('Channel')->badge(),
                TextColumn::make('visible_phone')->label('Nomor')->state(fn (MarketingActivity $record) => $record->visiblePhoneFor($this->leader())),
                TextColumn::make('source')->label('Sumber')
                    ->formatStateUsing(fn (string $state, MarketingActivity $record) => (self::SOURCES[$state] ?? $state).($record->review_required ? ' (perlu tinjauan)' : ''))->wrap(),
                TextColumn::make('recorded_status')->label('Status tercatat')
                    ->state(fn (MarketingActivity $record) => $record->is_contacted ? 'Sudah Dihubungi / terkunci' : 'Belum Dihubungi')->badge(),
            ])
            ->recordActions([
                Action::make('batchDetails')->label('Detail batch')->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->authorize(fn (MarketingActivity $record): bool => $record->source === 'clipboard_copy' && $record->batch !== null)
                    ->modalHeading('Detail batch copy')
                    ->modalContent(fn (MarketingActivity $record): View => view('filament.leader.partials.batch-details', ['batch' => $record->batch]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ]);
    }

    protected function getViewData(): array
    {
        $leader = $this->leader();

        return [
            'sources' => self::SOURCES,
            'filters' => $this->filters,
            'channelLabel' => User::channelLabel($this->filters['channel'] ?? $leader->effectiveMarketingChannel()),
            'summaries' => app(ActivitySummaryService::class)->byAssignment($this->activityQuery()->confirmedCopies()),
            'daily' => app(DashboardRecapService::class)->getLeaderDailyPerformance(
                $leader, $this->filters['start_date'] ?? null, $this->filters['end_date'] ?? null, $this->filters['channel'] ?? null,
            ),
        ];
    }

    private function activityQuery(): Builder
    {
        return app(ActivitySummaryService::class)->filteredReport($this->leader(), $this->filters);
    }
}
