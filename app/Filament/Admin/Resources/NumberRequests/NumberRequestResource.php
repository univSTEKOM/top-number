<?php

namespace App\Filament\Admin\Resources\NumberRequests;

use App\Filament\Admin\Resources\NumberRequests\Pages\ListNumberRequests;
use App\Filament\Admin\Resources\NumberRequests\Pages\ViewNumberRequest;
use App\Filament\Admin\Resources\SuperAdminResource;
use App\Models\NumberRequest;
use App\Models\NumberRequestLog;
use App\Models\Team;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class NumberRequestResource extends SuperAdminResource
{
    protected static ?string $model = NumberRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional & Stok';

    protected static ?string $navigationLabel = 'Permintaan & Transfer Stok';

    protected static ?string $modelLabel = 'Permintaan Stok';

    protected static ?string $pluralModelLabel = 'Permintaan & Transfer Stok';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'requester:id,name',
                'requesterTeam:id,name',
                'recipientTeam:id,name',
                'respondedBy:id,name',
                'logs.actor:id,name',
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Permintaan & Transfer Stok')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('requesterTeam.name')->label('Team Pemohon')->placeholder('-'),
                        TextEntry::make('requester.name')->label('Pemohon')->placeholder('-'),
                        TextEntry::make('recipientTeam.name')->label('Team Sumber')->placeholder('-'),
                        TextEntry::make('amount')->label('Jumlah Nomor')->numeric(),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('respondedBy.name')->label('Ditanggapi Oleh')->placeholder('-'),
                        TextEntry::make('message')->label('Pesan Pemohon')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('response_message')->label('Catatan Respon')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y H:i:s'),
                        TextEntry::make('responded_at')->label('Direspon')->dateTime('d M Y H:i:s')->placeholder('-'),
                    ]),

                Section::make('Log Riwayat Transfer')
                    ->schema([
                        RepeatableEntry::make('logs')
                            ->label('')
                            ->schema([
                                TextEntry::make('status')->label('Status')->badge(),
                                TextEntry::make('actor.name')->label('Pelaku')->placeholder('-'),
                                TextEntry::make('note')->label('Catatan')->columnSpan(2),
                                TextEntry::make('created_at')
                                    ->label('Waktu')
                                    ->state(fn (NumberRequestLog $record): string => (string) ($record->created_at ?? '-')),
                            ])
                            ->columns(5),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Tanggal')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('requesterTeam.name')->label('Team Pemohon')->placeholder('-')->searchable(),
                TextColumn::make('requester.name')->label('Pemohon')->placeholder('-')->searchable(),
                TextColumn::make('recipientTeam.name')->label('Team Sumber')->placeholder('-')->searchable(),
                TextColumn::make('amount')->label('Jumlah')->numeric()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        NumberRequest::STATUS_APPROVED => 'success',
                        NumberRequest::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('respondedBy.name')->label('Direspon Oleh')->placeholder('-'),
                TextColumn::make('responded_at')->label('Waktu Respon')->dateTime('d M Y H:i')->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        NumberRequest::STATUS_PENDING => 'Pending',
                        NumberRequest::STATUS_APPROVED => 'Disetujui',
                        NumberRequest::STATUS_REJECTED => 'Ditolak',
                    ]),
                SelectFilter::make('requester_team_id')
                    ->label('Team Pemohon')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('recipient_team_id')
                    ->label('Team Sumber')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNumberRequests::route('/'),
            'view' => ViewNumberRequest::route('/{record}'),
        ];
    }
}
