<?php

namespace App\Filament\Owner\Resources\Users;

use App\Filament\Owner\Resources\Users\Pages\CreateUser;
use App\Filament\Owner\Resources\Users\Pages\EditUser;
use App\Filament\Owner\Resources\Users\Pages\ListUsers;
use App\Filament\Owner\Resources\Users\Pages\ViewUser;
use App\Http\Controllers\SuperAdmin\UserManagementController;
use App\Models\ContactCopyBatch;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use App\Services\SystemAuditService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen';

    protected static ?string $navigationLabel = 'Manajemen Pengguna';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['team:id,name', 'teams:id,name', 'leader:id,name']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Akun')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Pengguna')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(User::class, 'email', ignoreRecord: true),

                        Select::make('role')
                            ->label('Role')
                            ->options([
                                User::ROLE_OWNER => 'Owner',
                                User::ROLE_SUPERADMIN => 'Superadmin',
                                User::ROLE_LEADER => 'Marketing Utama',
                                User::ROLE_SUB_LEADER => 'Asisten Marketing',
                            ])
                            ->required()
                            ->live()
                            ->disabled(fn (?User $record): bool => $record !== null && $record->id === auth()->id()),

                        Toggle::make('is_active')
                            ->label('Status Akun Aktif')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => $record !== null && $record->id === auth()->id())
                            ->helperText('Nonaktifkan akun tanpa menghapus riwayat atau snapshot aktivitas historis.'),

                        TextInput::make('password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Kosongkan jika tidak ingin mengganti password.' : null),
                    ]),

                Section::make('Penugasan Team & Channel')
                    ->description('Perubahan tim atau channel tidak mengubah kepemilikan kontak lama maupun snapshot aktivitas historis.')
                    ->columns(2)
                    ->visible(fn (Get $get): bool => in_array($get('role'), [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true))
                    ->schema([
                        Select::make('marketing_channel')
                            ->label('Channel Marketing')
                            ->options(function (Get $get): array {
                                if ($get('role') === User::ROLE_SUB_LEADER) {
                                    return [
                                        User::MARKETING_CHANNEL_TOPLOKER => 'Toploker',
                                        User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
                                    ];
                                }

                                return [
                                    User::MARKETING_CHANNEL_TOPLOKER => 'Toploker',
                                    User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
                                    User::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
                                ];
                            })
                            ->required(fn (Get $get): bool => in_array($get('role'), [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true))
                            ->live(),

                        Select::make('team_id')
                            ->label('Team Pemilik Stok')
                            ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->visible(fn (Get $get): bool => $get('role') === User::ROLE_LEADER)
                            ->required(fn (Get $get): bool => $get('role') === User::ROLE_LEADER),

                        Select::make('team_ids')
                            ->label('Team Penugasan Input')
                            ->multiple()
                            ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->visible(fn (Get $get): bool => $get('role') === User::ROLE_SUB_LEADER)
                            ->required(fn (Get $get): bool => $get('role') === User::ROLE_SUB_LEADER)
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                if ($record && $record->isSubLeader()) {
                                    $component->state(array_map('strval', $record->inputTeamIds()));
                                }
                            }),

                        Select::make('leader_id')
                            ->label('Marketing Utama Topmatch (Opsional)')
                            ->options(fn (): array => User::query()
                                ->where('role', User::ROLE_LEADER)
                                ->where('marketing_channel', User::MARKETING_CHANNEL_TOPMATCH)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->nullable()
                            ->visible(fn (Get $get): bool => $get('role') === User::ROLE_SUB_LEADER
                                && $get('marketing_channel') === User::MARKETING_CHANNEL_TOPMATCH),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Pengguna')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')->label('Nama Pengguna'),
                        TextEntry::make('email')->label('Email'),
                        TextEntry::make('role')
                            ->label('Role')
                            ->formatStateUsing(fn (User $record): string => $record->roleLabel())
                            ->badge(),
                        TextEntry::make('marketing_channel')
                            ->label('Channel')
                            ->formatStateUsing(fn (User $record): string => in_array($record->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true)
                                ? OwnerAnalyticsService::channelLabel($record->effectiveMarketingChannel())
                                : '-'),
                        TextEntry::make('team_display')
                            ->label('Team')
                            ->state(fn (User $record): string => static::formatUserTeams($record)),
                        IconEntry::make('is_active')
                            ->label('Status Aktif')
                            ->boolean()
                            ->state(fn (User $record): bool => $record->isActive()),
                        TextEntry::make('last_activity_at')
                            ->label('Aktivitas Terakhir')
                            ->dateTime('d M Y H:i:s')
                            ->placeholder('Belum tercatat'),
                        TextEntry::make('created_at')
                            ->label('Dibuat Pada')
                            ->dateTime('d M Y H:i'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Pengguna')
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),

                TextColumn::make('role')
                    ->label('Role')
                    ->formatStateUsing(fn (User $record): string => $record->roleLabel())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        User::ROLE_OWNER => 'danger',
                        User::ROLE_SUPERADMIN => 'warning',
                        User::ROLE_LEADER => 'info',
                        User::ROLE_SUB_LEADER => 'success',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('team_display')
                    ->label('Team')
                    ->state(fn (User $record): string => static::formatUserTeams($record))
                    ->wrap(),

                TextColumn::make('marketing_channel')
                    ->label('Channel')
                    ->state(fn (User $record): string => in_array($record->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true)
                        ? OwnerAnalyticsService::channelLabel($record->effectiveMarketingChannel())
                        : '-')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Toploker' => 'info',
                        'Topmatch' => 'primary',
                        'Kerja Malam' => 'warning',
                        default => 'gray',
                    }),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->state(fn (User $record): bool => $record->isActive())
                    ->sortable(),

                TextColumn::make('last_activity_at')
                    ->label('Aktivitas Terakhir')
                    ->dateTime('d M Y H:i')
                    ->since()
                    ->placeholder('Belum ada')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Role')
                    ->options([
                        User::ROLE_OWNER => 'Owner',
                        User::ROLE_SUPERADMIN => 'Superadmin',
                        User::ROLE_LEADER => 'Marketing Utama',
                        User::ROLE_SUB_LEADER => 'Asisten Marketing',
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
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $teamId = $data['value'] ?? null;
                        if (blank($teamId)) {
                            return $query;
                        }

                        return $query->where(fn (Builder $q) => $q
                            ->where('team_id', $teamId)
                            ->orWhereHas('teams', fn (Builder $t) => $t->where('teams.id', $teamId)));
                    }),

                TernaryFilter::make('is_active')
                    ->label('Status Akun')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->isActive() ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (User $record) => $record->isActive() ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->color(fn (User $record): string => $record->isActive() ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->authorize(fn (User $record): bool => auth()->user()?->can('update', $record) && $record->id !== auth()->id())
                    ->action(function (User $record, Action $action): void {
                        $blocked = DB::transaction(function () use ($record): bool {
                            $locked = User::whereKey($record->id)->lockForUpdate()->firstOrFail();
                            $nextStatus = ! $locked->isActive();

                            if (! $nextStatus && $locked->isLeader() && ContactCopyBatch::where('user_id', $locked->id)->unresolved()->exists()) {
                                return true;
                            }

                            $old = ['is_active' => $locked->isActive()];
                            $locked->forceFill(['is_active' => $nextStatus])->save();

                            app(SystemAuditService::class)->record(
                                auth()->user(),
                                $nextStatus ? 'user_activated' : 'user_deactivated',
                                $locked,
                                $locked->name,
                                $old,
                                ['is_active' => $nextStatus]
                            );

                            return false;
                        });

                        if ($blocked) {
                            Notification::make()
                                ->title('Akun tidak dapat dinonaktifkan')
                                ->body('Selesaikan reservasi copy sebelum menonaktifkan akun Marketing Utama.')
                                ->danger()
                                ->send();

                            $action->halt();
                        }

                        Notification::make()
                            ->title('Status akun diperbarui')
                            ->success()
                            ->send();
                    }),
                Action::make('resetPassword')
                    ->label('Reset Password')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Reset password akun ini ke password default (toploker@01)?')
                    ->authorize(fn (User $record): bool => auth()->user()?->can('update', $record) && $record->id !== auth()->id())
                    ->action(function (User $record): void {
                        $record->forceFill([
                            'password' => Hash::make(UserManagementController::DEFAULT_RESET_PASSWORD),
                            'remember_token' => Str::random(60),
                        ])->save();

                        app(SystemAuditService::class)->record(
                            auth()->user(),
                            'user_password_reset',
                            $record,
                            $record->name
                        );

                        Notification::make()
                            ->title('Password berhasil direset')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function formatUserTeams(User $record): string
    {
        if ($record->isLeader()) {
            return $record->team?->name ?? '-';
        }

        if ($record->isSubLeader()) {
            if ($record->teams->isNotEmpty()) {
                return $record->teams->pluck('name')->join(', ');
            }

            return $record->team?->name ?? '-';
        }

        return '-';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
