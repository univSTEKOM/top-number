<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MarketingChannelPreflight extends Command
{
    protected $signature = 'contacts:channel-preflight';

    protected $description = 'Read-only checks of actual assignments, stock, copy integrity and required schema.';

    private int $issues = 0;

    public function handle(): int
    {
        $this->issues = 0;
        $required = [
            'users' => ['role', 'team_id', 'marketing_channel'], 'teams' => ['id'],
            'team_user' => ['user_id', 'team_id'], 'migrations' => ['migration'],
            'number_requests' => ['requester_team_id', 'recipient_team_id', 'recipient_id', 'responded_by_id'],
            'number_request_logs' => ['number_request_id', 'actor_id', 'note'],
            'contacts' => ['team_id', 'phone', 'normalized_phone', 'status', 'is_contacted', 'pending_copy_batch_id'],
            'contact_histories' => ['team_id', 'normalized_phone', 'original_created_at'],
            'contact_channel_histories' => ['contact_id', 'original_contact_id', 'is_contacted'],
            'contact_phone_reservations' => ['normalized_phone', 'registered_at'],
            'contact_copy_batches' => ['status', 'user_id', 'actor_id', 'team_id', 'clipboard_uncertain', 'needs_review', 'completed_attempt_id'],
            'contact_copy_items' => ['batch_id', 'original_contact_id', 'normalized_phone'],
            'team_contact_claims' => ['batch_id', 'team_id', 'normalized_phone', 'completed_at'],
            'marketing_activities' => ['activity_key', 'source', 'team_id', 'actor_id', 'batch_id'],
            'contact_copy_attempts' => ['id', 'batch_id', 'status'],
            'copy_batch_events' => ['batch_id', 'event', 'actor_id', 'reason', 'occurred_at'],
        ];
        $ready = [];
        foreach ($required as $table => $columns) {
            $ready[$table] = Schema::hasTable($table) && Schema::hasColumns($table, $columns);
            $this->check('Struktur '.$table, $ready[$table] ? 0 : 1);
        }
        if ($ready['migrations']) {
            foreach (['2026_12_14_000001_add_team_ownership_to_number_requests', '2026_12_15_000001_allow_team_number_requests', '2026_12_15_000001_enforce_rolling_contact_duplicates', '2026_12_16_000001_create_contact_copy_records', '2026_12_17_000001_add_copy_attempts_and_review'] as $migration) {
                $this->check('Migration '.$migration, DB::table('migrations')->where('migration', $migration)->exists() ? 0 : 1);
            }
        }
        if ($ready['users'] && $ready['teams'] && $ready['team_user']) {
            $this->assignments();
        }
        if ($ready['contacts'] && $ready['contact_histories'] && $ready['teams']) {
            $this->stock();
        }
        if ($ready['contacts'] && $ready['contact_channel_histories']) {
            $this->check('Konflik status kontak/channel', DB::table('contacts as c')->whereExists(fn ($q) => $q->selectRaw('1')->from('contact_channel_histories as h')
                ->whereColumn('h.contact_id', 'c.id')->whereColumn('h.is_contacted', '!=', 'c.is_contacted'))->count());
        }
        if (! in_array(false, $ready, true)) {
            $this->schemaIntegrity();
            $this->reservations();
        }
        if ($ready['contact_phone_reservations']) {
            $driver = DB::getDriverName();
            $trigger = $driver === 'sqlite'
                ? DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'contacts_reserve_phone')->exists()
                : (in_array($driver, ['mysql', 'mariadb'], true) && DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())->where('TRIGGER_NAME', 'contacts_reserve_phone')->exists());
            $this->check('Trigger deduplikasi global', $trigger ? 0 : 1);
        }
        $this->line('Read-only: tidak ada akun, penugasan, kontak, reservasi atau konfigurasi yang diubah.');
        if ($this->issues) {
            $this->warn('Ada kondisi aktual yang perlu diperiksa. Tidak ada pemetaan atau rekonsiliasi otomatis.');
        }

        return $this->issues ? self::FAILURE : self::SUCCESS;
    }

    private function assignments(): void
    {
        $teams = DB::table('teams')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $users = DB::table('users')->get(['id', 'role', 'team_id', 'marketing_channel']);
        $pivots = DB::table('team_user')->get(['user_id', 'team_id']);
        $invalidLeaders = [];
        $invalidAssistants = [];
        foreach ($users as $user) {
            if ($user->role === User::ROLE_LEADER && (! in_array((int) $user->team_id, $teams, true) || ! in_array($user->marketing_channel ?? User::MARKETING_CHANNEL_TOPLOKER, User::allMarketingChannels(), true))) {
                $invalidLeaders[] = $user->id;
            }
            if ($user->role === User::ROLE_SUB_LEADER) {
                $assigned = $pivots->where('user_id', $user->id)->pluck('team_id')->map(fn ($id) => (int) $id)->all();
                $assigned = $assigned ?: ($user->team_id ? [(int) $user->team_id] : []);
                if (! $assigned || array_diff($assigned, $teams) || ! in_array($user->marketing_channel ?? User::MARKETING_CHANNEL_TOPLOKER, [User::MARKETING_CHANNEL_TOPLOKER, User::MARKETING_CHANNEL_TOPMATCH], true)) {
                    $invalidAssistants[] = $user->id;
                }
            }
        }
        $this->check('Marketing Utama tanpa tim/channel valid', count($invalidLeaders), $invalidLeaders);
        $this->check('Asisten tanpa penugasan valid (pivot atau fallback primary)', count($invalidAssistants), $invalidAssistants);
        $userIds = $users->pluck('id')->all();
        $orphans = $pivots->filter(fn ($p) => ! in_array((int) $p->team_id, $teams, true) || ! in_array($p->user_id, $userIds));
        $this->check('Relasi pivot orphan', $orphans->count());
        $this->check('Relasi pivot duplikat', $pivots->groupBy(fn ($p) => $p->user_id.':'.$p->team_id)->filter(fn ($rows) => $rows->count() > 1)->count());
    }

    private function stock(): void
    {
        foreach (['contacts', 'contact_histories'] as $table) {
            $unassigned = DB::table($table)->whereNull('team_id');
            $this->check($table.' tanpa tim', (clone $unassigned)->count(), (clone $unassigned)->limit(20)->pluck('id')->all());
            $this->check($table.' tim orphan', DB::table($table)->whereNotNull('team_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('teams')->whereColumn('teams.id', $table.'.team_id'))->count());
        }
        $invalid = [];
        $invalidCount = 0;
        DB::table('contacts')->select('id', 'phone', 'normalized_phone')->orderBy('id')->chunkById(500, function ($rows) use (&$invalid, &$invalidCount): void {
            foreach ($rows as $row) {
                if (! PhoneNumber::isValid((string) $row->normalized_phone) || PhoneNumber::normalize((string) $row->normalized_phone) !== $row->normalized_phone || $row->phone !== $row->normalized_phone) {
                    $invalidCount++;
                    if (count($invalid) < 20) {
                        $invalid[] = $row->id;
                    }
                }
            }
        });
        $this->check('Format nomor aktif tidak valid', $invalidCount, $invalid);
        $this->check('Konflik kolom status lama', DB::table('contacts')->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('is_contacted', false)->where(fn ($q) => $q->where('status', 'sudah_dihubungi')->orWhereNotNull('contacted_at')->orWhereNotNull('contacted_by_leader_id')))
            ->orWhere(fn ($q) => $q->where('is_contacted', true)->where('status', '!=', 'sudah_dihubungi')))->count());
    }

    private function reservations(): void
    {
        $indexes = Schema::getIndexes('team_contact_claims');
        $unique = collect($indexes)->contains(fn ($index) => $index['unique'] && $index['columns'] === ['team_id', 'normalized_phone']);
        $this->check('Constraint unik klaim tim/nomor', $unique ? 0 : 1);
        $this->check('Klaim tim/nomor duplikat', DB::table('team_contact_claims')->select('team_id', 'normalized_phone')->groupBy('team_id', 'normalized_phone')->havingRaw('COUNT(*) > 1')->get()->count());
        $this->check('Pointer reservasi orphan atau status tidak aktif', DB::table('contacts as c')->whereNotNull('c.pending_copy_batch_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_copy_batches as b')
            ->whereColumn('b.id', 'c.pending_copy_batch_id')->whereColumn('b.team_id', 'c.team_id')->whereIn('b.status', ['prepared', 'review']))->count());
        $this->check('Klaim dengan batch/status tidak konsisten', DB::table('team_contact_claims as c')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_copy_batches as b')->whereColumn('b.id', 'c.batch_id')->whereColumn('b.team_id', 'c.team_id')
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('b.status', ['prepared', 'review'])->whereNull('c.completed_at'))
                ->orWhere(fn ($q) => $q->whereIn('b.status', ['completed', 'consumed'])->whereNotNull('c.completed_at'))))->count());
        $broken = [];
        DB::table('contact_copy_batches')->whereIn('status', ['prepared', 'review'])->orderBy('id')->chunkById(200, function ($batches) use (&$broken): void {
            foreach ($batches as $batch) {
                $items = DB::table('contact_copy_items')->where('batch_id', $batch->id)->get();
                $ids = $items->pluck('original_contact_id')->all();
                $contacts = DB::table('contacts')->whereIn('id', $ids)->where('team_id', $batch->team_id)->where('pending_copy_batch_id', $batch->id)->get();
                $claims = DB::table('team_contact_claims')->where('batch_id', $batch->id)->where('team_id', $batch->team_id)->whereNull('completed_at')->pluck('normalized_phone')->sort()->values()->all();
                if (! $items->count() || $contacts->count() !== $items->count() || $claims !== $items->pluck('normalized_phone')->sort()->values()->all()
                    || $contacts->pluck('normalized_phone')->sort()->values()->all() !== $claims) {
                    $broken[] = $batch->id;
                }
            }
        });
        $this->check('Integritas item/reservasi batch', count($broken), array_slice($broken, 0, 20));
        $this->line('Batch unresolved: '.DB::table('contact_copy_batches')->whereIn('status', ['prepared', 'review'])->count());
        $this->line('Batch perlu tinjauan: '.DB::table('contact_copy_batches')->where('needs_review', true)->count().' (tidak dilepas otomatis)');
    }

    private function check(string $label, int $count, array $ids = []): void
    {
        $this->issues += $count;
        $this->line($label.': '.$count.($ids ? ' | ID '.implode(', ', $ids) : ''));
    }

    private function schemaIntegrity(): void
    {
        foreach ([
            'contact_phone_reservations' => ['normalized_phone'],
            'contact_copy_batches' => ['id'], 'contact_copy_attempts' => ['id'],
            'contact_copy_items' => ['batch_id', 'original_contact_id'],
            'marketing_activities' => ['activity_key'],
        ] as $table => $columns) {
            $this->check('Unique key '.$table, Schema::hasIndex($table, $columns, 'unique') ? 0 : 1);
        }
        foreach ([
            ['contact_copy_batches', 'user_id', 'users', 'set null'],
            ['marketing_activities', 'user_id', 'users', 'set null'],
            ['marketing_activities', 'batch_id', 'contact_copy_batches', 'restrict'],
            ['contact_copy_items', 'batch_id', 'contact_copy_batches', 'restrict'],
            ['team_contact_claims', 'batch_id', 'contact_copy_batches', 'restrict'],
            ['contact_copy_attempts', 'batch_id', 'contact_copy_batches', 'restrict'],
            ['copy_batch_events', 'batch_id', 'contact_copy_batches', 'restrict'],
            ['contact_channel_histories', 'contact_id', 'contacts', 'set null'],
            ['contact_channel_histories', 'marketing_user_id', 'users', 'set null'],
            ['number_requests', 'requester_team_id', 'teams', 'set null'],
            ['number_requests', 'recipient_team_id', 'teams', 'set null'],
            ['number_requests', 'recipient_id', 'users', 'set null'],
            ['number_requests', 'responded_by_id', 'users', 'set null'],
            ['number_request_logs', 'number_request_id', 'number_requests', 'cascade'],
        ] as [$table, $column, $parent, $onDelete]) {
            $valid = collect(Schema::getForeignKeys($table))->contains(fn ($fk) => $fk['columns'] === [$column]
                && $fk['foreign_table'] === $parent && $fk['foreign_columns'] === ['id'] && strtolower($fk['on_delete']) === $onDelete);
            $this->check('FK '.$table.'.'.$column, $valid ? 0 : 1);
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->check('Tabel channel non-InnoDB', DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->whereIn('TABLE_NAME', ['contacts', 'contact_histories', 'users', 'teams', 'team_user', 'contact_phone_reservations', 'contact_copy_batches', 'contact_copy_items', 'contact_copy_attempts', 'copy_batch_events', 'marketing_activities', 'team_contact_claims', 'contact_channel_histories', 'number_requests', 'number_request_logs'])
                ->where('ENGINE', '!=', 'InnoDB')->count());
        }
    }
}
