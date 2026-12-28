<?php

namespace App\Filament\Leader\Pages;

use App\Models\ContactHistory;
use App\Services\ContactFilter;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class LeaderArchive extends LeaderPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'arsip';

    protected static ?string $title = 'Arsip Kontak';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.leader.pages.archive';

    #[Locked]
    public array $filters = [];

    public function mount(): void
    {
        [, $this->filters] = ContactFilter::leaderArchive(request());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assistantInputHistory')->label('Riwayat input asisten')->icon(Heroicon::OutlinedClock)
                ->url(LeaderAssistantInputs::getUrl(panel: 'leader')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ContactFilter::leaderArchiveQuery($this->leader(), $this->filters))
            ->paginationPageOptions([10, 20, 50, 100])
            ->defaultPaginationPageOption($this->filters['per_page'] ?? 20)
            ->emptyStateHeading('Tidak ada arsip untuk filter ini')
            ->columns([
                TextColumn::make('contact_name')->label('Perusahaan')->placeholder('—')->wrap(),
                TextColumn::make('masked_phone')->label('Nomor')->state(fn (ContactHistory $record) => '****'.substr($record->phone, -4)),
                TextColumn::make('input_source')->label('Input oleh')->state(fn (ContactHistory $record) => $record->inputBy?->name ?? $record->subLeader?->name)->placeholder('—'),
                TextColumn::make('shared_status')->label('Status')->state(fn (ContactHistory $record) => $record->statusLabel())->badge(),
                TextColumn::make('archive_period')->label('Periode arsip'),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime('d M Y H:i'),
            ])
            ->recordActions([
                Action::make('evidence')->label('Bukti aktivitas')->icon(Heroicon::OutlinedDocumentText)
                    ->modalHeading('Bukti aktivitas arsip')
                    ->modalContent(fn (ContactHistory $record): View => view('filament.leader.partials.archive-evidence', ['record' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ]);
    }

    protected function getViewData(): array
    {
        $teamId = $this->leader()->stockTeamId();

        return [
            'filters' => $this->filters,
            'periods' => ContactHistory::where('team_id', $teamId)->distinct()->orderByDesc('archive_period')->pluck('archive_period'),
            'assistants' => ContactFilter::assignedAssistants($teamId)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
