<?php

namespace App\Filament\Owner\Resources\AuditLogs;

use App\Filament\Owner\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Owner\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Models\AuditLog;
use App\Models\User;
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
use UnitEnum;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan & Audit';

    protected static ?string $navigationLabel = 'Audit Konfigurasi';

    protected static ?string $modelLabel = 'Log Audit Konfigurasi';

    protected static ?string $pluralModelLabel = 'Audit Konfigurasi';

    protected static ?int $navigationSort = 3;

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Perubahan Konfigurasi')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('occurred_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                        TextEntry::make('action')->label('Aksi')->badge(),
                        TextEntry::make('actor_role')->label('Role Pelaku')->badge(),
                        TextEntry::make('actor_name')
                            ->label('Pelaku')
                            ->formatStateUsing(fn (?string $state, AuditLog $record): string => ($state ?? '-').' (#'.($record->actor_id ?? '?').')'),
                        TextEntry::make('target_type')->label('Tipe Target')->placeholder('-'),
                        TextEntry::make('target_label')
                            ->label('Target')
                            ->formatStateUsing(fn (?string $state, AuditLog $record): string => ($state ?? '-').($record->target_id ? ' (#'.$record->target_id.')' : '')),
                        TextEntry::make('ip_address')->label('IP Address')->placeholder('-'),
                        TextEntry::make('reason')->label('Catatan')->placeholder('-')->columnSpan(2),
                        TextEntry::make('old_values_json')
                            ->label('Nilai Sebelumnya')
                            ->state(fn (AuditLog $record): string => $record->old_values
                                ? json_encode($record->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                                : '-'),
                        TextEntry::make('new_values_json')
                            ->label('Nilai Baru')
                            ->state(fn (AuditLog $record): string => $record->new_values
                                ? json_encode($record->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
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
                    ->formatStateUsing(fn (?string $state, AuditLog $record): string => ($state ?? '-').' (#'.($record->actor_id ?? '?').')')
                    ->searchable(['actor_name', 'action', 'target_label']),
                TextColumn::make('actor_role')
                    ->label('Role')
                    ->badge(),
                TextColumn::make('action')
                    ->label('Aksi')
                    ->badge()
                    ->color('info'),
                TextColumn::make('target_type')
                    ->label('Objek')
                    ->placeholder('-'),
                TextColumn::make('target_label')
                    ->label('Target')
                    ->placeholder('-'),
                TextColumn::make('ip_address')
                    ->label('IP')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('actor_role')
                    ->label('Role Pelaku')
                    ->options([
                        User::ROLE_OWNER => 'Owner',
                        User::ROLE_SUPERADMIN => 'Superadmin',
                        User::ROLE_LEADER => 'Marketing Utama',
                        User::ROLE_SUB_LEADER => 'Asisten Marketing',
                    ]),
                SelectFilter::make('action')
                    ->label('Aksi')
                    ->options(fn (): array => AuditLog::query()
                        ->select('action')
                        ->distinct()
                        ->orderBy('action')
                        ->pluck('action', 'action')
                        ->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
