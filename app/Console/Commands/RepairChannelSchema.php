<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RepairChannelSchema extends Command
{
    protected $signature = 'contacts:channel-schema-repair {--apply : Explicitly resume known additive upgrade steps} {--backup-confirmed : Operator confirms a verified restorable backup}';

    protected $description = 'Inspect channel migration state read-only by default; gated roll-forward repair, never rollback.';

    private const PLAN = [
        '2026_12_14_000001_add_team_ownership_to_number_requests' => [],
        '2026_12_15_000001_allow_team_number_requests' => [],
        '2026_12_15_000001_enforce_rolling_contact_duplicates' => ['contact_phone_reservations'],
        '2026_12_16_000001_create_contact_copy_records' => ['contact_copy_batches', 'contact_copy_items', 'team_contact_claims', 'marketing_activities'],
        '2026_12_17_000001_add_copy_attempts_and_review' => ['contact_copy_attempts', 'copy_batch_events'],
    ];

    public function handle(): int
    {
        foreach (self::PLAN as $name => $tables) {
            $recorded = Schema::hasTable('migrations') && DB::table('migrations')->where('migration', $name)->exists();
            $this->line($name.' | recorded='.($recorded ? 'yes' : 'no'));
            foreach ($tables as $table) {
                $this->line('  '.$table.' | '.(Schema::hasTable($table) ? 'present' : 'missing'));
            }
        }
        if (! $this->option('apply')) {
            $this->info('READ-ONLY. No rows, schema or migration records changed. Review docs/CHANNEL_MIGRATION_RECOVERY.md.');

            return self::SUCCESS;
        }
        if (! $this->option('backup-confirmed') || ! app()->isDownForMaintenance()) {
            $this->error('Repair requires maintenance mode AND --backup-confirmed. Stop workers/scheduler/writers and verify backup first.');

            return self::FAILURE;
        }
        $driver = DB::getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->error('Unsupported database driver.');

            return self::FAILURE;
        }
        $lock = 'channel-schema:'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 32);
        if ($driver !== 'sqlite' && (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired !== 1) {
            $this->error('Another schema repair owns the database lock.');

            return self::FAILURE;
        }
        try {
            foreach (['users', 'teams', 'contacts', 'contact_histories', 'contact_channel_histories', 'number_requests', 'number_request_logs'] as $table) {
                if (! Schema::hasTable($table)) {
                    throw new \RuntimeException('Missing core table '.$table.'; restore/investigate the backup instead of creating empty business tables.');
                }
            }
            // A recorded migration with a missing evidence table is data loss/corruption,
            // not an interrupted migration. Never disguise it with a fresh empty table.
            foreach (self::PLAN as $name => $tables) {
                if (DB::table('migrations')->where('migration', $name)->exists()) {
                    foreach ($tables as $table) {
                        if (! Schema::hasTable($table)) {
                            throw new \RuntimeException('Recorded migration has missing evidence table '.$table.'; restore and review manually.');
                        }
                    }
                }
            }
            if ($driver !== 'sqlite') {
                $invalidEngines = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                    ->whereIn('TABLE_NAME', ['users', 'teams', 'contacts', 'contact_histories', 'contact_channel_histories', 'contact_phone_reservations', 'contact_copy_batches', 'contact_copy_items', 'team_contact_claims', 'marketing_activities', 'contact_copy_attempts', 'copy_batch_events', 'number_requests', 'number_request_logs'])
                    ->where('ENGINE', '!=', 'InnoDB')->exists();
                if ($invalidEngines) {
                    throw new \RuntimeException('Non-transactional engine found; no automatic engine conversion.');
                }
            }
            foreach (array_keys(self::PLAN) as $name) {
                $this->line('Resume known upgrade: '.$name);
                $migration = require database_path('migrations/'.$name.'.php');
                $migration->up();
            }
            $this->info('Known steps converged. No migration records were inserted. Run the normal pending migrations and read-only preflight after reviewing evidence.');

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            $this->warn('Stopped. MySQL DDL may already be committed; preserve this state and use the recovery runbook. Never reset or rollback evidence.');

            return self::FAILURE;
        } finally {
            if ($driver !== 'sqlite') {
                DB::select('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
    }
}
