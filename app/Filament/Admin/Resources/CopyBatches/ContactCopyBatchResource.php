<?php

namespace App\Filament\Admin\Resources\CopyBatches;

use App\Filament\Admin\Resources\CopyBatches\Pages\ListContactCopyBatches;
use App\Filament\Admin\Resources\CopyBatches\Pages\ViewContactCopyBatch;
use App\Filament\Admin\Resources\SuperAdminResource;
use App\Models\ContactCopyBatch;
use App\Models\Team;
use App\Models\User;
use App\Services\CopyAuditService;
use App\Services\CopyReservationReviewService;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use UnitEnum;

class ContactCopyBatchResource extends SuperAdminResource
{
    protected static ?string $model = ContactCopyBatch::class;

    protected static ?string $slug = 'copy-batches';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional & Stok';

    protected static ?string $navigationLabel = 'Reservasi Copy';

    protected static ?string $modelLabel = 'Reservasi Copy';

    protected static ?string $pluralModelLabel = 'Reservasi Copy';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['team:id,name'])
            ->withCount(['items', 'events']);
    }

    public static function resolveAction(): Action
    {
        return Action::make('resolveBatch')
            ->label('Keputusan Administratif')
            ->icon(Heroicon::OutlinedScale)
            ->color('warning')
            ->visible(fn (ContactCopyBatch $record): bool => in_array($record->status, ['prepared', 'review'], true))
            ->authorize(fn (ContactCopyBatch $record): bool => static::canView($record)
                && in_array($record->status, ['prepared', 'review'], true))
            ->modalHeading('Tinjauan & Penyelesaian Reservasi Copy')
            ->modalDescription('Tidak ada expiry atau pelepasan massal. Jika hasil clipboard tidak pasti, jangan lepaskan nomor; gunakan penahanan atau penutupan konservatif tanpa kredit target.')
            ->form(function (ContactCopyBatch $record): array {
                $options = [
                    'hold' => 'Tahan untuk tinjauan (review)',
                    'resume' => 'Izinkan pelaku melanjutkan batch yang sama',
                    'consume' => 'Tutup konservatif: nomor tetap terkunci, tanpa kredit target',
                ];

                $canCancel = ! $record->clipboard_uncertain
                    && ! $record->attempts()->where('status', '!=', 'failed')->exists();

                if ($canCancel) {
                    $options['cancel'] = 'Batalkan: sudah dipastikan aman untuk dilepas';
                }

                return [
                    Select::make('action')
                        ->label('Keputusan Administratif')
                        ->options($options)
                        ->required(),
                    Textarea::make('reason')
                        ->label('Alasan & Hasil Pemeriksaan')
                        ->placeholder('Minimal 10 karakter penjelasan pemeriksaan reservasi')
                        ->required()
                        ->minLength(10)
                        ->maxLength(2000)
                        ->rows(3),
                    Checkbox::make('acknowledged')
                        ->label('Saya telah meninjau kemungkinan nomor sudah disalin dan memahami dampak keputusan ini.')
                        ->accepted()
                        ->required(),
                ];
            })
            ->action(function (ContactCopyBatch $record, array $data, Action $action): void {
                $user = auth()->user();

                try {
                    app(CopyReservationReviewService::class)->resolve(
                        $user,
                        $record->id,
                        (string) ($data['action'] ?? ''),
                        (string) ($data['reason'] ?? '')
                    );

                    Notification::make()
                        ->title('Keputusan administratif tercatat')
                        ->body('Penutupan konservatif tidak menambah target copy.')
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    app(CopyAuditService::class)->record(
                        $user,
                        'admin_resolution_rejected',
                        $record,
                        'Keputusan ditolak',
                        ['status' => $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 422]
                    );

                    Notification::make()
                        ->title('Keputusan ditolak')
                        ->body($e instanceof ValidationException ? 'Periksa kelengkapan alasan dan persetujuan.' : $e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Reservasi Batch (Tahap 1)')
                    ->description('Tidak ada expiry atau pelepasan massal. Nomor yang mungkin sudah disalin harus tetap terkunci.')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('id')->label('Batch UUID'),
                        TextEntry::make('actor_snapshot')
                            ->label('Pelaku Snapshot')
                            ->state(fn (ContactCopyBatch $record): string => ($record->actor_name ?? '-').' (#'.($record->actor_id ?? '?').')'),
                        TextEntry::make('team.name')->label('Team')->placeholder('Tanpa Team'),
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

                Section::make('Nomor Tertahan dalam Reservasi')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('original_contact_id')->label('ID Kontak')->prefix('#'),
                                TextEntry::make('contact_name')->label('Nama Kontak')->placeholder('-'),
                                TextEntry::make('city')->label('Kota')->placeholder('-'),
                                TextEntry::make('phone')->label('Nomor'),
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
                TextColumn::make('id')->label('Batch ID')->limit(12)->searchable(),
                TextColumn::make('actor_name')
                    ->label('Pelaku Snapshot')
                    ->formatStateUsing(fn (?string $state, ContactCopyBatch $record): string => ($state ?? '-').' (#'.($record->actor_id ?? '?').')')
                    ->searchable(),
                TextColumn::make('team.name')->label('Team')->placeholder('-'),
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
                        default => 'gray',
                    }),
                IconColumn::make('clipboard_uncertain')->label('Uncertain')->boolean(),
                IconColumn::make('needs_review')->label('Review')->boolean(),
                TextColumn::make('items_count')->label('Item')->numeric(),
                TextColumn::make('attempt_count')->label('Attempt')->numeric(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status_scope')
                    ->label('Filter Status')
                    ->default('attention')
                    ->options([
                        'attention' => 'Perlu Perhatian (Pending / Review)',
                        'unresolved' => 'Unresolved (Prepared / Review)',
                        'prepared' => 'Prepared',
                        'review' => 'Review',
                        'completed' => 'Completed',
                        'consumed' => 'Consumed (Hold Konservatif)',
                        'cancelled' => 'Cancelled',
                        'all' => 'Semua Status',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? 'all') {
                            'attention' => $query->where(fn (Builder $q) => $q->whereIn('status', ['prepared', 'review'])->orWhere('needs_review', true)),
                            'unresolved' => $query->unresolved(),
                            'prepared', 'review', 'completed', 'consumed', 'cancelled' => $query->where('status', $data['value']),
                            default => $query,
                        };
                    }),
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
                static::resolveAction(),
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
