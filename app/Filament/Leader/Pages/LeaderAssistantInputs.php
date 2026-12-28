<?php

namespace App\Filament\Leader\Pages;

use App\Models\Contact;
use App\Models\User;
use App\Services\ActivitySummaryService;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeaderAssistantInputs extends LeaderPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'aktivitas/input-asisten';

    protected static ?string $title = 'Aktivitas & Performa';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.leader.pages.assistant-inputs';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->inputs())
            ->heading('Riwayat input Asisten Marketing')
            ->defaultSort('created_at', 'desc')
            ->paginationPageOptions([20, 50, 100])
            ->emptyStateHeading('Belum ada input asisten untuk filter ini')
            ->columns([
                TextColumn::make('created_at')->label('Waktu input')->dateTime('d M Y H:i:s')->placeholder('Waktu tidak diketahui')->sortable(['contacts.created_at']),
                TextColumn::make('assistant_name')->label('Asisten Marketing')
                    ->placeholder(fn (Contact $record): string => 'Asisten #'.$record->assistant_id)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereLike('authors.name', "%{$search}%")),
                TextColumn::make('contact_name')->label('Perusahaan')->placeholder('—')->searchable()->wrap(),
                TextColumn::make('masked_phone')->label('Nomor')->state(fn (Contact $record): string => '****'.substr($record->phone, -4)),
                TextColumn::make('city')->label('Kota')->placeholder('—')->searchable(),
                TextColumn::make('marketing_channel')->label('Channel input')->formatStateUsing(fn (string $state): string => User::channelLabel($state))
                    ->placeholder('—')->badge(),
                TextColumn::make('is_archived')->label('Penyimpanan')->formatStateUsing(fn ($state): string => $state ? 'Arsip' : 'Stok')->badge(),
            ])
            ->filters([
                SelectFilter::make('assistant_id')->label('Asisten Marketing')
                    ->options(fn (): array => $this->inputs()->select('contacts.assistant_id', 'authors.name as assistant_name')
                        ->distinct()->orderBy('assistant_name')->pluck('assistant_name', 'assistant_id')
                        ->map(fn (?string $name, int $id): string => $name ?? 'Asisten #'.$id)->all()),
                Filter::make('input_date')->label('Tanggal input')->schema([
                    DatePicker::make('from')->label('Tanggal mulai'),
                    DatePicker::make('until')->label('Tanggal akhir')->afterOrEqual('from'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('contacts.created_at', '>=', $date))
                    ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('contacts.created_at', '<=', $date))),
            ]);
    }

    private function inputs(): Builder
    {
        return app(ActivitySummaryService::class)->assistantInputs($this->leader());
    }
}
