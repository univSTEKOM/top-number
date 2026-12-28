<?php

namespace App\Filament\Assistant\Pages;

use App\Models\ContactHistory;
use App\Services\AssistantContactQueries;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class AssistantArchive extends AssistantPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'arsip';

    protected static ?string $title = 'Riwayat Nomor Saya';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.assistant.pages.archive';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->archive()->withSharedStatus(includeOriginalContactEvidence: true))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('archive_period')->orderByDesc('id'))
            ->paginationPageOptions([10, 20, 50, 100])
            ->defaultPaginationPageOption(20)
            ->searchPlaceholder('Cari nama atau nomor')
            ->splitSearchTerms(false)
            ->emptyStateHeading('Tidak ada arsip untuk filter ini')
            ->columns([
                TextColumn::make('contact_name')->label('Nama perusahaan')->placeholder('—')->wrap()
                    ->searchable(['contact_name', 'phone', 'normalized_phone']),
                TextColumn::make('phone')->label('Nomor HP')->extraAttributes(['style' => 'user-select: none']),
                TextColumn::make('status_label')->label('Status')->badge()->state(fn (ContactHistory $record): string => $record->statusLabel())
                    ->color(fn (ContactHistory $record): string => match (true) {
                        $record->requiresLegacyReview() => 'warning',
                        $record->isSharedContacted() => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('archive_period')->label('Periode arsip')->formatStateUsing(fn (string $state): string => $this->formatPeriod($state)),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime('d M Y H:i'),
            ])
            ->filters([
                SelectFilter::make('archive_period')->label('Periode arsip')->options(fn (): array => $this->archive()
                    ->distinct()->orderByDesc('archive_period')->pluck('archive_period', 'archive_period')
                    ->map($this->formatPeriod(...))->all()),
            ])
            ->recordActions([
                Action::make('evidence')->label('Bukti aktivitas')->icon(Heroicon::OutlinedDocumentText)
                    ->modalHeading('Bukti aktivitas arsip')
                    ->modalContent(fn (ContactHistory $record): View => view('filament.assistant.partials.archive-evidence', [
                        'record' => $record,
                        'activities' => $record->activities()->where('team_id', $record->team_id)->orderByDesc('occurred_at')->get(),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ]);
    }

    private function archive(): Builder
    {
        return app(AssistantContactQueries::class)->archive(static::assistant());
    }

    private function formatPeriod(string $period): string
    {
        return Carbon::createFromFormat('!Y-m', $period)->translatedFormat('F Y');
    }
}
