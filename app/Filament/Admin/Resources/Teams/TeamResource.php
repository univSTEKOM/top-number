<?php

namespace App\Filament\Admin\Resources\Teams;

use App\Filament\Admin\Resources\SuperAdminResource;
use App\Filament\Admin\Resources\Teams\Pages\CreateTeam;
use App\Filament\Admin\Resources\Teams\Pages\EditTeam;
use App\Filament\Admin\Resources\Teams\Pages\ListTeams;
use App\Filament\Admin\Resources\Teams\Pages\ViewTeam;
use App\Models\Contact;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TeamResource extends SuperAdminResource
{
    protected static ?string $model = Team::class;

    protected static bool $readOnly = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen';

    protected static ?string $navigationLabel = 'Manajemen Team';

    protected static ?string $modelLabel = 'Team';

    protected static ?string $pluralModelLabel = 'Team';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount(['leaders', 'subLeaders', 'contacts', 'contactHistories']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Team')
                    ->description('Mengubah nama team tidak mengubah kepemilikan kontak secara otomatis.')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Team')
                            ->required()
                            ->maxLength(255)
                            ->unique(Team::class, 'name', ignoreRecord: true),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi & Performa Team')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('Nama Team'),
                        TextEntry::make('contacts_count')
                            ->label('Kontak Aktif')
                            ->state(fn (Team $record): int => Contact::query()->where('team_id', $record->id)->count())
                            ->numeric(),
                        TextEntry::make('contact_histories_count')
                            ->label('Kontak Arsip')
                            ->state(fn (Team $record): int => $record->contactHistories()->count())
                            ->numeric(),
                        TextEntry::make('available_stock')
                            ->label('Stok Tersedia (Periode Aktif)')
                            ->state(fn (Team $record): int => Contact::query()
                                ->where('team_id', $record->id)
                                ->where('period_key', Contact::activePeriodKey())
                                ->availableForCopy()
                                ->count())
                            ->numeric(),
                        TextEntry::make('copied_today')
                            ->label('Sudah Dihubungi Hari Ini')
                            ->state(fn (Team $record): int => MarketingActivity::confirmedCopies()
                                ->where('team_id', $record->id)
                                ->whereBetween('occurred_at', [now()->startOfDay(), now()->endOfDay()])
                                ->count())
                            ->numeric(),
                        TextEntry::make('copied_month')
                            ->label('Sudah Dihubungi Bulan Ini')
                            ->state(fn (Team $record): int => MarketingActivity::confirmedCopies()
                                ->where('team_id', $record->id)
                                ->whereBetween('occurred_at', [now()->startOfMonth(), now()->endOfMonth()])
                                ->count())
                            ->numeric(),
                    ]),

                Section::make('Anggota Team (Dinamis)')
                    ->description('Daftar Marketing Utama (pemilik stok) dan Asisten Marketing (penugasan input).')
                    ->schema([
                        RepeatableEntry::make('dynamic_members')
                            ->label('')
                            ->state(function (Team $record): array {
                                $leaders = User::query()
                                    ->where('role', User::ROLE_LEADER)
                                    ->where('team_id', $record->id)
                                    ->orderBy('name')
                                    ->get();

                                $assistants = User::query()
                                    ->where('role', User::ROLE_SUB_LEADER)
                                    ->where(fn (Builder $q) => $q
                                        ->whereHas('teams', fn (Builder $t) => $t->where('teams.id', $record->id))
                                        ->orWhere(fn (Builder $fb) => $fb->whereDoesntHave('teams')->where('team_id', $record->id)))
                                    ->orderBy('name')
                                    ->get();

                                return $leaders->concat($assistants)->map(fn (User $member): array => [
                                    'name' => $member->name,
                                    'email' => $member->email,
                                    'role' => $member->roleLabel(),
                                    'channel' => OwnerAnalyticsService::channelLabel($member->effectiveMarketingChannel()),
                                    'status' => $member->isActive() ? 'Aktif' : 'Nonaktif',
                                ])->all();
                            })
                            ->columns(5)
                            ->schema([
                                TextEntry::make('name')->label('Nama'),
                                TextEntry::make('email')->label('Email'),
                                TextEntry::make('role')->label('Role')->badge(),
                                TextEntry::make('channel')->label('Channel'),
                                TextEntry::make('status')->label('Status')->badge(),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Team')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('leaders_count')
                    ->label('Marketing Utama')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('assistants_count')
                    ->label('Asisten Marketing')
                    ->state(function (Team $record): int {
                        return User::query()
                            ->where('role', User::ROLE_SUB_LEADER)
                            ->where(fn (Builder $q) => $q
                                ->whereHas('teams', fn (Builder $t) => $t->where('teams.id', $record->id))
                                ->orWhere(fn (Builder $fb) => $fb->whereDoesntHave('teams')->where('team_id', $record->id)))
                            ->count();
                    })
                    ->numeric(),

                TextColumn::make('contacts_count')
                    ->label('Kontak Aktif')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('available_stock')
                    ->label('Stok Tersedia')
                    ->state(fn (Team $record): int => Contact::query()
                        ->where('team_id', $record->id)
                        ->where('period_key', Contact::activePeriodKey())
                        ->availableForCopy()
                        ->count())
                    ->numeric(),

                TextColumn::make('contact_histories_count')
                    ->label('Arsip')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('copied_today')
                    ->label('Dihubungi Hari Ini')
                    ->state(fn (Team $record): int => MarketingActivity::confirmedCopies()
                        ->where('team_id', $record->id)
                        ->whereBetween('occurred_at', [now()->startOfDay(), now()->endOfDay()])
                        ->count())
                    ->numeric(),

                TextColumn::make('copied_month')
                    ->label('Dihubungi Bulan Ini')
                    ->state(fn (Team $record): int => MarketingActivity::confirmedCopies()
                        ->where('team_id', $record->id)
                        ->whereBetween('occurred_at', [now()->startOfMonth(), now()->endOfMonth()])
                        ->count())
                    ->numeric(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTeams::route('/'),
            'create' => CreateTeam::route('/create'),
            'view' => ViewTeam::route('/{record}'),
            'edit' => EditTeam::route('/{record}/edit'),
        ];
    }
}
