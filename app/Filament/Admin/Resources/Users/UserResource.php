<?php

namespace App\Filament\Admin\Resources\Users;

use App\Filament\Admin\Resources\SuperAdminResource;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Http\Controllers\SuperAdmin\UserManagementController;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use App\Services\SystemAuditService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use UnitEnum;

class UserResource extends SuperAdminResource
{
    protected static ?string $model = User::class;

    protected static bool $readOnly = false;

    protected static bool $allowDelete = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen';

    protected static ?string $navigationLabel = 'Manajemen Pengguna';

    protected static ?string $modelLabel = 'User Marketing';

    protected static ?string $pluralModelLabel = 'User Marketing';

    protected static ?int $navigationSort = 1;

    protected static function canSuperAdminView(?Model $record): bool
    {
        return $record === null || ($record instanceof User && in_array($record->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true));
    }

    protected static function canSuperAdminMutate(?Model $record): bool
    {
        return $record === null || ($record instanceof User && in_array($record->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true));
    }

    protected static function canSuperAdminDelete(?Model $record): bool
    {
        return $record instanceof User && in_array($record->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('role', [User::ROLE_LEADER, User::ROLE_SUB_LEADER])
            ->with(['team:id,name', 'teams:id,name', 'leader:id,name']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Akun Marketing')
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
                            ->label('Role Marketing')
                            ->options([
                                User::ROLE_LEADER => 'Marketing Utama',
                                User::ROLE_SUB_LEADER => 'Asisten Marketing',
                            ])
                            ->default(User::ROLE_LEADER)
                            ->required()
                            ->live()
                            ->disabled(fn (string $operation): bool => $operation === 'edit'),

                        Toggle::make('is_active')
                            ->label('Status Akun Aktif')
                            ->default(true)
                            ->helperText('Nonaktifkan akun tanpa menghapus snapshot aktivitas historis.'),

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
                            ->default(User::MARKETING_CHANNEL_TOPLOKER)
                            ->required()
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
                Section::make('Detail User Marketing')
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
                            ->formatStateUsing(fn (User $record): string => OwnerAnalyticsService::channelLabel($record->effectiveMarketingChannel()))
                            ->badge(),
                        TextEntry::make('team_display')
                            ->label('Team')
                            ->state(fn (User $record): string => static::formatUserTeams($record)),
                        TextEntry::make('leader.name')
                            ->label('Leader Penanggung Jawab')
                            ->placeholder('-'),
                        IconEntry::make('is_active')
                            ->label('Status Aktif')
                            ->boolean()
                            ->state(fn (User $record): bool => $record->isActive()),
                        TextEntry::make('last_activity_at')
                            ->label('Aktivitas Terakhir')
                            ->dateTime('d M Y H:i:s')
                            ->placeholder('Belum tercatat'),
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
                    ->color(fn (string $state): string => $state === User::ROLE_LEADER ? 'info' : 'success')
                    ->sortable(),

                TextColumn::make('team_display')
                    ->label('Team')
                    ->state(fn (User $record): string => static::formatUserTeams($record))
                    ->wrap(),

                TextColumn::make('marketing_channel')
                    ->label('Channel')
                    ->state(fn (User $record): string => OwnerAnalyticsService::channelLabel($record->effectiveMarketingChannel()))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Topmatch' => 'primary',
                        'Kerja Malam' => 'warning',
                        default => 'info',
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
                Action::make('resetPassword')
                    ->label('Reset Password')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Reset password user marketing ini ke password default (toploker@01)?')
                    ->authorize(fn (User $record): bool => static::can('update', $record))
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
                            ->title("Password {$record->name} berhasil direset ke password default.")
                            ->success()
                            ->send();
                    }),
                DeleteAction::make()
                    ->authorize(fn (User $record): bool => static::can('delete', $record))
                    ->using(function (User $record, DeleteAction $action): bool {
                        $blocked = DB::transaction(function () use ($record): bool {
                            $locked = User::whereKey($record->id)->lockForUpdate()->firstOrFail();

                            if (! in_array($locked->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true)) {
                                return true;
                            }

                            if (ContactCopyBatch::where('user_id', $locked->id)->unresolved()->exists()) {
                                return true;
                            }

                            if ($locked->role === User::ROLE_LEADER) {
                                User::where('leader_id', $locked->id)->update(['leader_id' => null]);
                                Contact::where('leader_id', $locked->id)->update(['leader_id' => null]);
                            }

                            if ($locked->role === User::ROLE_SUB_LEADER) {
                                Contact::where('sub_leader_id', $locked->id)->update(['sub_leader_id' => null]);
                            }

                            $snapshot = [
                                'name' => $locked->name,
                                'email' => $locked->email,
                                'role' => $locked->role,
                                'team_id' => $locked->team_id,
                                'marketing_channel' => $locked->marketing_channel,
                            ];

                            $locked->delete();

                            app(SystemAuditService::class)->record(
                                auth()->user(),
                                'user_deleted',
                                $locked,
                                $snapshot['name'],
                                $snapshot
                            );

                            return false;
                        });

                        if ($blocked) {
                            Notification::make()
                                ->title('User tidak dapat dihapus')
                                ->body('Selesaikan reservasi copy sebelum menghapus akun.')
                                ->danger()
                                ->send();

                            $action->halt();

                            return false;
                        }

                        return true;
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
