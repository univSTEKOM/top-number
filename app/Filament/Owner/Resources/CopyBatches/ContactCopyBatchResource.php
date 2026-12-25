<?php

namespace App\Filament\Owner\Resources\CopyBatches;

use App\Filament\Owner\Resources\Contacts\ContactResource;
use App\Filament\Owner\Resources\CopyBatches\Pages\ListContactCopyBatches;
use App\Filament\Owner\Resources\CopyBatches\Pages\ViewContactCopyBatch;
use App\Models\ContactCopyBatch;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ContactCopyBatchResource extends Resource
{
    protected static ?string $model = ContactCopyBatch::class;

    protected static ?string $slug = 'copy-batches';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional & Monitoring';

    protected static ?string $navigationLabel = 'Pemeriksaan Reservasi';

    protected static ?string $modelLabel = 'Reservasi Copy';

    protected static ?string $pluralModelLabel = 'Reservasi Copy';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['team:id,name', 'items', 'attempts', 'events'])
            ->withCount(['items', 'events']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Reservasi Batch (Read-Only Monitoring)')
                    ->description('Penyelesaian/pembatalan reservasi mengikuti pengamanan Tahap 1 melalui jalur operasional yang sah.')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('id')->label('Batch UUID'),
                        TextEntry::make('actor_snapshot')
                            ->label('Pelaku Snapshot')
                            ->state(fn (ContactCopyBatch $record): string => ($record->actor_name ?? '-').' (#'.($record->actor_id ?? '?').')'),
                        TextEntry::make('team.name')
                            ->label('Team')
                            ->placeholder('Tim #'),
                        TextEntry::make('marketing_channel')
                            ->label('Channel')
                            ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                            ->badge(),
                        TextEntry::make('status')->label('Status')->badge(),
                        IconEntry::make('clipboard_uncertain')->label('Clipboard Tidak Pasti')->boolean(),
                        IconEntry::make('needs_review')->label('Perlu Tinjauan')->boolean(),
                        TextEntry::make('attempt_count')->label('Jumlah Percobaan')->numeric(),
                        TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y H:i:s'),
                        TextEntry::make('last_attempt_at')->label('Percobaan Terakhir')->dateTime('d M Y H:i:s')->placeholder('-'),
                        TextEntry::make('last_retry_at')->label('Retry Terakhir')->dateTime('d M Y H:i:s')->placeholder('-'),
                        TextEntry::make('copied_at')->label('Waktu Copy')->dateTime('d M Y H:i:s')->placeholder('-'),
                        TextEntry::make('review_reason')->label('Alasan Review / Penahanan')->placeholder('-')->columnSpanFull(),
                    ]),

                Section::make('Item dalam Reservasi (Nomor Tersamarkan)')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('original_contact_id')->label('ID Kontak')->prefix('#'),
                                TextEntry::make('contact_name')->label('Nama Kontak')->placeholder('-'),
                                TextEntry::make('city')->label('Kota')->placeholder('-'),
                                TextEntry::make('phone')
                                    ->label('Nomor')
                                    ->formatStateUsing(fn (?string $state): string => ContactResource::maskPhone($state)),
                            ]),
                    ]),

                Section::make('Percobaan Clipboard')
                    ->schema([
                        RepeatableEntry::make('attempts')
                            ->label('')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('id')->label('Attempt UUID'),
                                TextEntry::make('status')->label('Status')->badge(),
                                TextEntry::make('started_at')->label('Mulai')->dateTime('d M Y H:i:s'),
                                TextEntry::make('failure_reason')->label('Alasan Gagal')->placeholder('-'),
                            ]),
                    ]),

                Section::make('Audit Trail Reservasi & Penyelesaian')
                    ->schema([
                        RepeatableEntry::make('events')
                            ->label('')
                            ->columns(5)
                            ->schema([
                                TextEntry::make('occurred_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                                TextEntry::make('event')->label('Event')->badge(),
                                TextEntry::make('actor_name')
                                    ->label('Pelaku')
                                    ->formatStateUsing(fn ($state, $record): string => ($state ?? '-').' ('.($record->actor_role ?? '-').')'),
                                TextEntry::make('to_status')
                                    ->label('Transisi Status')
                                    ->state(fn ($record): string => ($record->from_status ?? '-').' -> '.($record->to_status ?? '-')),
                                TextEntry::make('reason')->label('Alasan')->placeholder('-'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('Batch ID')
                    ->limit(12)
                    ->searchable(),
                TextColumn::make('actor_name')
                    ->label('Pelaku Snapshot')
                    ->formatStateUsing(fn (?string $state, ContactCopyBatch $record): string => ($state ?? '-').' (#'.($record->actor_id ?? '?').')')
                    ->searchable(),
                TextColumn::make('team.name')
                    ->label('Team')
                    ->placeholder('-'),
                TextColumn::make('marketing_channel')
                    ->label('Channel')
                    ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                    ->badge(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'completed' => 'success',
                        'prepared', 'review' => 'warning',
                        'consumed' => 'info',
                        'cancelled' => 'gray',
                        default => 'gray',
                    }),
                IconColumn::make('clipboard_uncertain')->label('Uncertain')->boolean(),
                IconColumn::make('needs_review')->label('Review')->boolean(),
                TextColumn::make('items_count')->label('Item')->numeric(),
                TextColumn::make('attempt_count')->label('Attempt')->numeric(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status Batch')
                    ->options([
                        'prepared' => 'Prepared (Pending)',
                        'review' => 'Review (Ditahan)',
                        'completed' => 'Completed',
                        'consumed' => 'Consumed (Hold Konservatif)',
                        'cancelled' => 'Cancelled',
                    ]),
                TernaryFilter::make('needs_review')->label('Perlu Tinjauan'),
                TernaryFilter::make('clipboard_uncertain')->label('Clipboard Tidak Pasti'),
                SelectFilter::make('team_id')
                    ->label('Team')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('marketing_channel')
                    ->label('Channel')
                    ->options([
                        User::MARKETING_CHANNEL_TOPLOKER => 'Toploker',
                        User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
                        User::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContactCopyBatches::route('/'),
            'view' => ViewContactCopyBatch::route('/{record}'),
        ];
    }
}
