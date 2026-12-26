<?php

namespace App\Filament\Admin\Resources\Contacts;

use App\Filament\Admin\Resources\Contacts\Pages\ListContacts;
use App\Filament\Admin\Resources\Contacts\Pages\ViewContact;
use App\Filament\Admin\Resources\SuperAdminResource;
use App\Models\Contact;
use App\Models\CopyBatchEvent;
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

class ContactResource extends SuperAdminResource
{
    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional & Stok';

    protected static ?string $navigationLabel = 'Data Kontak';

    protected static ?string $modelLabel = 'Kontak';

    protected static ?string $pluralModelLabel = 'Data Kontak';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withSharedStatus()
            ->with([
                'team:id,name',
                'subLeader:id,name',
                'inputBy:id,name',
                'leader:id,name',
                'pendingCopyBatch:id,status,actor_name,clipboard_uncertain,needs_review',
                'contactChannelHistories',
            ]);
    }

    public static function reservationStatusLabel(Contact $record): string
    {
        if ($record->pending_copy_batch_id) {
            $batch = $record->pendingCopyBatch;
            $suffix = $batch ? ' ('.$batch->status.($batch->clipboard_uncertain ? ', uncertain' : '').')' : '';

            return 'Direservasi'.$suffix;
        }

        if ($record->phone_reserved) {
            return 'Direservasi (klaim aktif)';
        }

        if ($record->phone_claimed) {
            return 'Sudah diklaim tim';
        }

        return 'Bebas reservasi';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Kontak')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('phone')->label('Nomor'),
                        TextEntry::make('contact_name')->label('Nama Kontak / Perusahaan')->placeholder('-'),
                        TextEntry::make('city')->label('Kota')->placeholder('-'),
                        TextEntry::make('team.name')->label('Team Pemilik')->placeholder('Tanpa Team'),
                        TextEntry::make('marketing_channel')
                            ->label('Sumber Input (Channel)')
                            ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                            ->badge(),
                        TextEntry::make('assistant_name')
                            ->label('Asisten Penginput')
                            ->state(fn (Contact $record): string => $record->inputBy?->name ?? $record->subLeader?->name ?? '-'),
                        TextEntry::make('stock_status')
                            ->label('Status Kontak')
                            ->state(fn (Contact $record): string => $record->stockStatusLabel())
                            ->badge(),
                        TextEntry::make('reservation_status')
                            ->label('Status Reservasi')
                            ->state(fn (Contact $record): string => static::reservationStatusLabel($record))
                            ->badge(),
                        TextEntry::make('period_key')->label('Periode'),
                        TextEntry::make('pending_copy_batch_id')->label('Batch Reservasi Aktif')->placeholder('-'),
                        TextEntry::make('created_at')->label('Tanggal Input')->dateTime('d M Y H:i:s'),
                        TextEntry::make('contacted_at')->label('Waktu Dihubungi')->dateTime('d M Y H:i:s')->placeholder('-'),
                    ]),

                Section::make('Riwayat Aktivitas & Bukti Kontak')
                    ->schema([
                        RepeatableEntry::make('activity_history')
                            ->label('Aktivitas Terkait')
                            ->state(function (Contact $record): array {
                                return MarketingActivity::query()
                                    ->where('original_contact_id', $record->id)
                                    ->orWhere(function (Builder $q) use ($record): void {
                                        if ($record->team_id && $record->normalized_phone) {
                                            $q->where('team_id', $record->team_id)
                                                ->where('normalized_phone', $record->normalized_phone);
                                        } else {
                                            $q->whereRaw('1 = 0');
                                        }
                                    })
                                    ->orderByDesc('occurred_at')
                                    ->orderByDesc('id')
                                    ->get()
                                    ->map(fn (MarketingActivity $activity): array => [
                                        'occurred_at' => $activity->occurred_at?->format('d M Y H:i:s') ?? '-',
                                        'actor' => $activity->actorLabel(),
                                        'channel' => OwnerAnalyticsService::channelLabel($activity->marketing_channel),
                                        'source' => $activity->source,
                                        'status' => $activity->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi',
                                        'batch_id' => $activity->batch_id ?? '-',
                                    ])
                                    ->all();
                            })
                            ->columns(3)
                            ->schema([
                                TextEntry::make('occurred_at')->label('Waktu'),
                                TextEntry::make('actor')->label('Pelaku Snapshot'),
                                TextEntry::make('channel')->label('Channel'),
                                TextEntry::make('source')->label('Sumber')->badge(),
                                TextEntry::make('status')->label('Status'),
                                TextEntry::make('batch_id')->label('Batch ID'),
                            ]),

                        RepeatableEntry::make('batch_events')
                            ->label('Audit Event Reservasi Aktif')
                            ->visible(fn (Contact $record): bool => filled($record->pending_copy_batch_id))
                            ->state(function (Contact $record): array {
                                if (! $record->pending_copy_batch_id) {
                                    return [];
                                }

                                return CopyBatchEvent::query()
                                    ->where('batch_id', $record->pending_copy_batch_id)
                                    ->orderByDesc('id')
                                    ->get()
                                    ->map(fn (CopyBatchEvent $event): array => [
                                        'occurred_at' => $event->occurred_at?->format('d M Y H:i:s') ?? '-',
                                        'event' => $event->event,
                                        'actor' => ($event->actor_name ?? '-').' ('.($event->actor_role ?? '-').')',
                                        'reason' => $event->reason ?? '-',
                                    ])
                                    ->all();
                            })
                            ->columns(4)
                            ->schema([
                                TextEntry::make('occurred_at')->label('Waktu'),
                                TextEntry::make('event')->label('Event')->badge(),
                                TextEntry::make('actor')->label('Pelaku'),
                                TextEntry::make('reason')->label('Keterangan'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginationMode(PaginationMode::Simple)
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('phone')
                    ->label('Nomor')
                    ->searchable(['contact_name', 'phone', 'normalized_phone', 'city']),

                TextColumn::make('contact_name')
                    ->label('Nama Kontak')
                    ->placeholder('-')
                    ->limit(30)
                    ->searchable(),

                TextColumn::make('team.name')
                    ->label('Team Pemilik')
                    ->placeholder('Tanpa Team')
                    ->sortable(),

                TextColumn::make('marketing_channel')
                    ->label('Sumber Input')
                    ->formatStateUsing(fn (?string $state): string => OwnerAnalyticsService::channelLabel($state))
                    ->badge(),

                TextColumn::make('assistant_name')
                    ->label('Asisten Penginput')
                    ->state(fn (Contact $record): string => $record->inputBy?->name ?? $record->subLeader?->name ?? '-'),

                TextColumn::make('stock_status')
                    ->label('Status Kontak')
                    ->state(fn (Contact $record): string => $record->stockStatusLabel())
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        $state === 'Sudah Dihubungi' => 'success',
                        $state === 'Sedang dicopy' => 'warning',
                        str_contains($state, 'verifikasi') || str_contains($state, 'tinjauan') => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('reservation_status')
                    ->label('Status Reservasi')
                    ->state(fn (Contact $record): string => static::reservationStatusLabel($record))
                    ->badge()
                    ->color(fn (Contact $record): string => $record->isReservedForCopy() ? 'warning' : ($record->phone_claimed ? 'info' : 'gray')),

                TextColumn::make('period_key')
                    ->label('Periode')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Tanggal Input')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('team_id')
                    ->label('Team')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),

                SelectFilter::make('leader_team')
                    ->label('Marketing Utama (Stok Tim)')
                    ->options(fn (): array => User::query()
                        ->where('role', User::ROLE_LEADER)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $leaderId = $data['value'] ?? null;
                        if (blank($leaderId)) {
                            return $query;
                        }

                        $leader = User::find($leaderId);
                        if (! $leader || ! $leader->team_id) {
                            return $query->whereRaw('1 = 0');
                        }

                        return $query->where('contacts.team_id', $leader->team_id);
                    }),

                SelectFilter::make('marketing_channel')
                    ->label('Sumber Channel')
                    ->options([
                        User::MARKETING_CHANNEL_TOPLOKER => 'Toploker',
                        User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
                        User::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
                    ]),

                SelectFilter::make('period_key')
                    ->label('Periode')
                    ->default(fn (): string => Contact::activePeriodKey())
                    ->options(fn (): array => Contact::query()
                        ->select('period_key')
                        ->whereNotNull('period_key')
                        ->distinct()
                        ->orderByDesc('period_key')
                        ->pluck('period_key', 'period_key')
                        ->all()),

                SelectFilter::make('stock_state')
                    ->label('Status Stok')
                    ->options([
                        'available' => 'Siap Dicopy',
                        'uncontacted' => 'Belum Dihubungi',
                        'contacted' => 'Sudah Dihubungi',
                        'reserved' => 'Sedang Direservasi',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'available' => $query->availableForCopy(),
                            'uncontacted' => $query->sharedUncontacted(),
                            'contacted' => $query->sharedContacted(),
                            'reserved' => $query->whereNotNull('contacts.pending_copy_batch_id'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContacts::route('/'),
            'view' => ViewContact::route('/{record}'),
        ];
    }
}
