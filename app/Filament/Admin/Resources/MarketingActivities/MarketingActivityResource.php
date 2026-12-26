<?php

namespace App\Filament\Admin\Resources\MarketingActivities;

use App\Filament\Admin\Resources\MarketingActivities\Pages\ListMarketingActivities;
use App\Filament\Admin\Resources\MarketingActivities\Pages\ViewMarketingActivity;
use App\Filament\Admin\Resources\SuperAdminResource;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class MarketingActivityResource extends SuperAdminResource
{
    protected static ?string $model = MarketingActivity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan & Riwayat';

    protected static ?string $navigationLabel = 'Riwayat & Bukti Aktivitas';

    protected static ?string $modelLabel = 'Bukti Aktivitas';

    protected static ?string $pluralModelLabel = 'Riwayat & Bukti Aktivitas';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['team:id,name']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Bukti Aktivitas Historis (Immutable Snapshot)')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('activity_key')->label('Activity Key'),
                        TextEntry::make('source')
                            ->label('Sumber Bukti')
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'clipboard_copy' => 'Copy Terkonfirmasi',
                                'administrative_hold' => 'Penutupan Administratif (Tanpa Kredit Target)',
                                default => 'Status Kontak Lama',
                            })
                            ->badge(),
                        TextEntry::make('actor_snapshot')
                            ->label('Pelaku Snapshot')
                            ->state(fn (MarketingActivity $record): string => $record->actorLabel()),
                        TextEntry::make('team.name')->label('Team Snapshot')->placeholder('Tanpa Team'),
                        TextEntry::make('marketing_channel')
                            ->label('Channel Snapshot')
                            ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                            ->badge(),
                        TextEntry::make('phone')->label('Nomor'),
                        TextEntry::make('contact_name')->label('Nama Kontak')->placeholder('-'),
                        IconEntry::make('is_contacted')->label('Sudah Dihubungi')->boolean(),
                        IconEntry::make('review_required')->label('Perlu Tinjauan')->boolean(),
                        TextEntry::make('batch_id')->label('Batch ID')->placeholder('-'),
                        TextEntry::make('occurred_at')->label('Waktu Aktivitas')->dateTime('d M Y H:i:s')->placeholder('-'),
                        TextEntry::make('legacy_evidence_json')
                            ->label('Bukti Legacy / Metadata')
                            ->columnSpanFull()
                            ->state(fn (MarketingActivity $record): string => $record->legacy_evidence
                                ? json_encode($record->legacy_evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                                : '-'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginationMode(PaginationMode::Simple)
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('Waktu')->dateTime('d M Y H:i:s')->sortable()->placeholder('-'),
                TextColumn::make('actor_snapshot')
                    ->label('Pelaku Snapshot')
                    ->state(fn (MarketingActivity $record): string => $record->actorLabel())
                    ->searchable(['actor_name', 'contact_name', 'phone']),
                TextColumn::make('team.name')->label('Team Snapshot')->placeholder('Tanpa Team'),
                TextColumn::make('marketing_channel')
                    ->label('Channel')
                    ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                    ->badge(),
                TextColumn::make('phone')->label('Nomor'),
                TextColumn::make('source')
                    ->label('Sumber')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'clipboard_copy' => 'Copy Terkonfirmasi',
                        'administrative_hold' => 'Hold Administratif',
                        default => 'Status Lama',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'clipboard_copy' => 'success',
                        'administrative_hold' => 'warning',
                        default => 'gray',
                    }),
                IconColumn::make('review_required')->label('Review')->boolean(),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label('Sumber')
                    ->options([
                        'clipboard_copy' => 'Copy Terkonfirmasi',
                        'legacy_status' => 'Status Lama',
                        'administrative_hold' => 'Hold Administratif',
                    ]),
                SelectFilter::make('marketing_channel')
                    ->label('Channel')
                    ->options([
                        User::MARKETING_CHANNEL_TOPLOKER => 'Toploker',
                        User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
                        User::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
                    ]),
                SelectFilter::make('team_id')
                    ->label('Team')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                Filter::make('occurred_at')
                    ->form([
                        DatePicker::make('start_date')->label('Dari Tanggal'),
                        DatePicker::make('end_date')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['start_date'] ?? null, fn (Builder $q, string $date) => $q->where('occurred_at', '>=', Carbon::parse($date)->startOfDay()))
                            ->when($data['end_date'] ?? null, fn (Builder $q, string $date) => $q->where('occurred_at', '<=', Carbon::parse($date)->endOfDay()));
                    }),
                TernaryFilter::make('review_required')->label('Perlu Tinjauan'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMarketingActivities::route('/'),
            'view' => ViewMarketingActivity::route('/{record}'),
        ];
    }
}
