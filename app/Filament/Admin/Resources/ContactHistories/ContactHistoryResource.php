<?php

namespace App\Filament\Admin\Resources\ContactHistories;

use App\Filament\Admin\Resources\ContactHistories\Pages\ListContactHistories;
use App\Filament\Admin\Resources\ContactHistories\Pages\ViewContactHistory;
use App\Filament\Admin\Resources\SuperAdminResource;
use App\Models\ContactHistory;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ContactHistoryResource extends SuperAdminResource
{
    protected static ?string $model = ContactHistory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan & Riwayat';

    protected static ?string $navigationLabel = 'Archive Kontak';

    protected static ?string $modelLabel = 'Arsip Kontak';

    protected static ?string $pluralModelLabel = 'Arsip Kontak';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withSharedStatus()
            ->with(['team:id,name', 'subLeader:id,name', 'inputBy:id,name', 'leader:id,name', 'activities']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Arsip Kontak')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('phone')->label('Nomor'),
                        TextEntry::make('contact_name')->label('Nama Kontak')->placeholder('-'),
                        TextEntry::make('city')->label('Kota')->placeholder('-'),
                        TextEntry::make('team.name')->label('Team')->placeholder('Tanpa Team'),
                        TextEntry::make('marketing_channel')
                            ->label('Channel Sumber')
                            ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                            ->badge(),
                        TextEntry::make('assistant_name')
                            ->label('Penginput')
                            ->state(fn (ContactHistory $record): string => $record->inputBy?->name ?? $record->subLeader?->name ?? '-'),
                        TextEntry::make('archive_period')->label('Periode Arsip'),
                        TextEntry::make('status_label')
                            ->label('Status Tercatat')
                            ->state(fn (ContactHistory $record): string => $record->statusLabel())
                            ->badge(),
                        TextEntry::make('original_created_at')->label('Tanggal Input Asli')->dateTime('d M Y H:i:s'),
                        TextEntry::make('archived_at')->label('Diarsipkan Pada')->dateTime('d M Y H:i:s'),
                    ]),

                Section::make('Bukti Aktivitas Historis Terkait')
                    ->schema([
                        RepeatableEntry::make('related_activities')
                            ->label('')
                            ->state(function (ContactHistory $record): array {
                                return MarketingActivity::query()
                                    ->when($record->contact_id, fn (Builder $q) => $q->where('original_contact_id', $record->contact_id))
                                    ->when(! $record->contact_id && $record->team_id && $record->normalized_phone, fn (Builder $q) => $q
                                        ->where('team_id', $record->team_id)
                                        ->where('normalized_phone', $record->normalized_phone))
                                    ->orderByDesc('occurred_at')
                                    ->get()
                                    ->map(fn (MarketingActivity $activity): array => [
                                        'occurred_at' => $activity->occurred_at?->format('d M Y H:i:s') ?? '-',
                                        'actor' => $activity->actorLabel(),
                                        'channel' => OwnerAnalyticsService::channelLabel($activity->marketing_channel),
                                        'source' => $activity->source,
                                        'status' => $activity->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi',
                                    ])
                                    ->all();
                            })
                            ->columns(5)
                            ->schema([
                                TextEntry::make('occurred_at')->label('Waktu'),
                                TextEntry::make('actor')->label('Pelaku Snapshot'),
                                TextEntry::make('channel')->label('Channel'),
                                TextEntry::make('source')->label('Sumber')->badge(),
                                TextEntry::make('status')->label('Status'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginationMode(PaginationMode::Simple)
            ->defaultSort('archive_period', 'desc')
            ->columns([
                TextColumn::make('archive_period')->label('Periode Arsip')->sortable(),
                TextColumn::make('phone')
                    ->label('Nomor')
                    ->searchable(['contact_name', 'phone', 'normalized_phone']),
                TextColumn::make('contact_name')
                    ->label('Nama Kontak')
                    ->placeholder('-')
                    ->limit(30)
                    ->searchable(),
                TextColumn::make('team.name')->label('Team')->placeholder('Tanpa Team'),
                TextColumn::make('marketing_channel')
                    ->label('Channel')
                    ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                    ->badge(),
                TextColumn::make('assistant_name')
                    ->label('Penginput')
                    ->state(fn (ContactHistory $record): string => $record->inputBy?->name ?? $record->subLeader?->name ?? '-'),
                TextColumn::make('status_label')
                    ->label('Status')
                    ->state(fn (ContactHistory $record): string => $record->statusLabel())
                    ->badge(),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('archive_period')
                    ->label('Periode Arsip')
                    ->options(fn (): array => ContactHistory::query()
                        ->select('archive_period')
                        ->distinct()
                        ->orderByDesc('archive_period')
                        ->pluck('archive_period', 'archive_period')
                        ->all()),
                SelectFilter::make('team_id')
                    ->label('Team')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('leader_id')
                    ->label('Marketing Utama')
                    ->options(fn (): array => User::query()->where('role', User::ROLE_LEADER)->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('sub_leader_id')
                    ->label('Asisten Marketing')
                    ->options(fn (): array => User::query()->where('role', User::ROLE_SUB_LEADER)->orderBy('name')->pluck('name', 'id')->all()),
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
            'index' => ListContactHistories::route('/'),
            'view' => ViewContactHistory::route('/{record}'),
        ];
    }
}
