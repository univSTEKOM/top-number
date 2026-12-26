<?php

namespace App\Filament\Owner\Resources\CopyBatchEvents;

use App\Filament\Owner\Resources\CopyBatchEvents\Pages\ListCopyBatchEvents;
use App\Filament\Owner\Resources\CopyBatchEvents\Pages\ViewCopyBatchEvent;
use App\Models\CopyBatchEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CopyBatchEventResource extends Resource
{
    protected static ?string $model = CopyBatchEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan & Audit';

    protected static ?string $navigationLabel = 'Audit Aktivitas Copy';

    protected static ?string $modelLabel = 'Event Copy & Admin';

    protected static ?string $pluralModelLabel = 'Audit Aktivitas Copy';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['team:id,name']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Event Audit')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('occurred_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                        TextEntry::make('event')->label('Event')->badge(),
                        TextEntry::make('actor_role')->label('Role Pelaku')->badge(),
                        TextEntry::make('actor_name')
                            ->label('Pelaku')
                            ->formatStateUsing(fn (?string $state, CopyBatchEvent $record): string => ($state ?? '-').' (#'.($record->actor_id ?? '?').')'),
                        TextEntry::make('team.name')->label('Team')->placeholder('-'),
                        TextEntry::make('marketing_channel')
                            ->label('Channel')
                            ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state)),
                        TextEntry::make('batch_id')->label('Batch UUID')->placeholder('-'),
                        TextEntry::make('attempt_id')->label('Attempt UUID')->placeholder('-'),
                        TextEntry::make('status_transition')
                            ->label('Transisi Status')
                            ->state(fn (CopyBatchEvent $record): string => ($record->from_status ?? '-').' -> '.($record->to_status ?? '-')),
                        TextEntry::make('reason')->label('Alasan')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('metadata_json')
                            ->label('Metadata Request / Timing')
                            ->columnSpanFull()
                            ->state(fn (CopyBatchEvent $record): string => $record->metadata
                                ? json_encode($record->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                                : '-'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginationMode(PaginationMode::Simple)
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),
                TextColumn::make('actor_name')
                    ->label('Pelaku')
                    ->formatStateUsing(fn (?string $state, CopyBatchEvent $record): string => ($state ?? '-').' (#'.($record->actor_id ?? '?').')')
                    ->searchable(['actor_name', 'event', 'reason']),
                TextColumn::make('actor_role')
                    ->label('Role')
                    ->badge()
                    ->color(fn (?string $state): string => $state === User::ROLE_SUPERADMIN ? 'warning' : 'info'),
                TextColumn::make('event')
                    ->label('Event')
                    ->badge(),
                TextColumn::make('team.name')
                    ->label('Team')
                    ->placeholder('-'),
                TextColumn::make('marketing_channel')
                    ->label('Channel')
                    ->formatStateUsing(fn (?string $state): string => $state ? OwnerAnalyticsService::channelLabel($state) : '-'),
                TextColumn::make('reason')
                    ->label('Keterangan')
                    ->limit(40)
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('actor_role')
                    ->label('Role Pelaku')
                    ->options([
                        User::ROLE_SUPERADMIN => 'Superadmin',
                        User::ROLE_LEADER => 'Marketing Utama',
                    ]),
                SelectFilter::make('event')
                    ->label('Jenis Event')
                    ->options(fn (): array => CopyBatchEvent::query()
                        ->select('event')
                        ->distinct()
                        ->orderBy('event')
                        ->pluck('event', 'event')
                        ->all()),
                SelectFilter::make('team_id')
                    ->label('Team')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCopyBatchEvents::route('/'),
            'view' => ViewCopyBatchEvent::route('/{record}'),
        ];
    }
}
