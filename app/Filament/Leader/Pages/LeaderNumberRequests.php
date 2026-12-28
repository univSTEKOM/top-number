<?php

namespace App\Filament\Leader\Pages;

use App\Models\Contact;
use App\Models\NumberRequest;
use App\Models\Team;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class LeaderNumberRequests extends LeaderPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'permintaan';

    protected static ?string $title = 'Permintaan Nomor';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.leader.pages.requests';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => NumberRequest::forLeader($this->leader())
                ->with(['requester:id,name', 'requesterTeam:id,name', 'recipientTeam:id,name', 'respondedBy:id,name', 'logs.actor:id,name'])
                ->latest()->orderByDesc('id'))
            ->heading('Riwayat permintaan')
            ->paginationPageOptions([20])
            ->emptyStateHeading('Belum ada permintaan nomor')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
                TextColumn::make('requester.name')->label('Pemohon')->placeholder('Pengguna tidak tersedia')
                    ->description(fn (NumberRequest $record) => $record->requesterTeam?->name ?? 'Tim tidak tersedia'),
                TextColumn::make('recipientTeam.name')->label('Tim sumber')->placeholder('Tim tidak tercatat'),
                TextColumn::make('amount')->label('Jumlah'),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (string $state) => match ($state) {
                    NumberRequest::STATUS_APPROVED => 'Disetujui',
                    NumberRequest::STATUS_REJECTED => 'Ditolak',
                    default => 'Menunggu',
                })->color(fn (string $state) => match ($state) {
                    NumberRequest::STATUS_APPROVED => 'success',
                    NumberRequest::STATUS_REJECTED => 'danger',
                    default => 'warning',
                }),
                TextColumn::make('response_actor')->label('Ditanggapi oleh')
                    ->state(fn (NumberRequest $record) => $record->isPending() ? null : ($record->respondedBy?->name ?? $record->logs->last(fn ($log) => $log->status === $record->status)?->actor?->name))
                    ->description(fn (NumberRequest $record) => $record->responded_at?->format('d M Y H:i'))
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('requestDetails')->label('Detail')->icon(Heroicon::OutlinedDocumentText)
                    ->modalHeading('Detail permintaan')
                    ->modalContent(fn (NumberRequest $record): View => view('filament.leader.partials.request-details', ['record' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                $this->responseAction('approve', 'Setujui', 'success'),
                $this->responseAction('reject', 'Tolak', 'danger'),
            ]);
    }

    protected function getViewData(): array
    {
        $leader = $this->leader();
        $stock = Contact::activeTeamStock($leader);

        return [
            'teams' => Team::numberRequestSources($leader)->orderBy('name')->get(['id', 'name']),
            'pendingCount' => NumberRequest::where('recipient_team_id', $leader->stockTeamId())->where('status', NumberRequest::STATUS_PENDING)->count(),
            'available' => (clone $stock)->availableForCopy()->count(),
            'uncontacted' => $stock->sharedUncontacted()->count(),
        ];
    }

    private function responseAction(string $name, string $label, string $color): Action
    {
        return Action::make($name)->label($label)->color($color)
            ->authorize(fn (NumberRequest $record): bool => $record->canRespond($this->leader()))
            ->formWrapper(false)
            ->modalHeading($label.' permintaan nomor')
            ->modalContent(fn (NumberRequest $record): View => view('filament.leader.partials.request-response', [
                'record' => $record, 'endpoint' => route('leader.requests.'.$name, $record), 'label' => $label, 'color' => $color,
            ]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Batal');
    }
}
