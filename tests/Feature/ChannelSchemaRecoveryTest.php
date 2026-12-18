<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactCopyService;
use App\Support\ResumableChannelSchema;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChannelSchemaRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function migration(string $prefix)
    {
        if ($prefix === '2026_12_15_000001') {
            $prefix .= '_enforce';
        }

        return require collect(glob(database_path('migrations/'.$prefix.'*.php')))->sole();
    }

    public function test_all_five_upgrades_can_resume_without_changing_completed_evidence_stock_or_trigger(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $actor = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'topmatch']);
        $phone = fake()->unique()->numerify('628##########');
        $contact = Contact::create(['team_id' => $team->id, 'phone' => $phone, 'normalized_phone' => $phone, 'period_key' => Contact::activePeriodKey()]);
        $copy = app(ContactCopyService::class);
        $batch = $copy->prepare($actor, (string) Str::uuid(), [$contact->id]);
        $attempt = (string) Str::uuid();
        $copy->startAttempt($actor, $batch->id, $attempt);
        $copy->complete($actor, $batch->id, now()->toIso8601String(), $attempt);
        $request = NumberRequest::create(['requester_id' => $actor->id, 'requester_team_id' => $team->id, 'recipient_team_id' => $team->id, 'amount' => 1, 'status' => 'approved', 'responded_by_id' => $actor->id]);
        $request->logs()->create(['actor_id' => $actor->id, 'status' => 'approved', 'note' => 'Historical response evidence']);
        $tables = ['contacts', 'users', 'team_user', 'number_requests', 'number_request_logs', 'contact_copy_batches', 'contact_copy_items', 'contact_copy_attempts', 'copy_batch_events', 'team_contact_claims', 'marketing_activities', 'contact_phone_reservations'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()->toArray();
        }
        $trigger = DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql');
        for ($i = 0; $i < 2; $i++) {
            foreach (['2026_12_14_000001', '2026_12_15_000001_allow', '2026_12_15_000001', '2026_12_16_000001', '2026_12_17_000001'] as $prefix) {
                $this->migration($prefix)->up();
            }
        }
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->get()->toArray(), $table);
        }
        $this->assertSame($trigger, DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql'));
    }

    public function test_missing_indexes_foreign_key_and_trigger_are_repaired_without_rewriting_history(): void
    {
        $trigger = DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql');
        DB::unprepared('DROP TRIGGER contacts_reserve_phone');
        Schema::table('marketing_activities', fn (Blueprint $table) => $table->dropUnique(['activity_key']));
        Schema::table('contact_copy_items', fn (Blueprint $table) => $table->dropForeign(['batch_id']));
        Schema::table('contact_channel_histories', fn (Blueprint $table) => $table->dropForeign(['contact_id']));
        $this->migration('2026_12_15_000001')->up();
        $this->migration('2026_12_16_000001')->up();
        $this->assertTrue(Schema::hasIndex('marketing_activities', ['activity_key'], 'unique'));
        $this->assertTrue(collect(Schema::getForeignKeys('contact_copy_items'))->contains(fn ($fk) => $fk['columns'] === ['batch_id']));
        $this->assertTrue(collect(Schema::getForeignKeys('contact_channel_histories'))->contains(fn ($fk) => $fk['columns'] === ['contact_id'] && $fk['on_delete'] === 'set null'));
        $this->assertSame($trigger, DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql'));
    }

    public function test_partial_stage_one_columns_resume_in_place(): void
    {
        $migration = $this->migration('2026_12_17_000001');
        $migration->down();
        Schema::table('contact_copy_batches', fn (Blueprint $table) => $table->boolean('clipboard_uncertain')->default(false));
        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasColumns('contact_copy_batches', ['clipboard_uncertain', 'completed_attempt_id', 'attempt_count']));
        $this->assertTrue(Schema::hasTable('copy_batch_events'));
        $this->assertDatabaseCount('copy_batch_events', 0);
    }

    public function test_unknown_partial_table_is_rejected_without_destroying_its_data(): void
    {
        Schema::create('partial_channel_fixture', fn (Blueprint $table) => $table->id());
        DB::table('partial_channel_fixture')->insert(['id' => 42]);
        try {
            ResumableChannelSchema::create('partial_channel_fixture', function (Blueprint $table) {
                $table->id();
                $table->string('evidence');
            });
            $this->fail('Unknown columns must not be guessed.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Incomplete columns', $e->getMessage());
        }
        $this->assertDatabaseHas('partial_channel_fixture', ['id' => 42]);
        $this->assertFalse(Schema::hasColumn('partial_channel_fixture', 'evidence'));
    }

    public function test_changed_dedup_trigger_is_not_silently_replaced(): void
    {
        $trigger = DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql');
        DB::unprepared('DROP TRIGGER contacts_reserve_phone');
        $changed = str_replace('>= 7', '>= 8', $trigger);
        DB::unprepared($changed);
        try {
            $this->migration('2026_12_15_000001')->up();
            $this->fail('Trigger discrepancy must stop recovery.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('NOT dropped or replaced', $e->getMessage());
        }
        $this->assertSame($changed, DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql'));
    }

    public function test_repair_command_is_read_only_by_default_and_apply_requires_both_guards(): void
    {
        $before = DB::table('migrations')->get()->toArray();
        $this->artisan('contacts:channel-schema-repair')->expectsOutputToContain('READ-ONLY')->assertSuccessful();
        $this->artisan('contacts:channel-schema-repair', ['--apply' => true])->assertFailed();
        $this->artisan('contacts:channel-schema-repair', ['--apply' => true, '--backup-confirmed' => true])->assertFailed();
        $this->assertEquals($before, DB::table('migrations')->get()->toArray());
        $this->assertDatabaseCount('copy_batch_events', 0);
    }

    public function test_repair_command_can_restore_known_constraints_without_faking_migration_records(): void
    {
        $this->mock(MaintenanceMode::class, fn ($mock) => $mock->shouldReceive('active')->andReturn(true));
        Schema::table('marketing_activities', fn (Blueprint $table) => $table->dropUnique(['activity_key']));
        $before = DB::table('migrations')->get()->toArray();
        $this->artisan('contacts:channel-preflight')->expectsOutput('Unique key marketing_activities: 1')->assertFailed();
        $this->artisan('contacts:channel-schema-repair', ['--apply' => true, '--backup-confirmed' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasIndex('marketing_activities', ['activity_key'], 'unique'));
        $this->assertEquals($before, DB::table('migrations')->get()->toArray());
        $this->assertDatabaseCount('marketing_activities', 0);
        $this->artisan('contacts:channel-preflight')->assertSuccessful();
    }

    public function test_recorded_migration_with_missing_evidence_table_is_never_disguised_as_empty_success(): void
    {
        $this->mock(MaintenanceMode::class, fn ($mock) => $mock->shouldReceive('active')->andReturn(true));
        Schema::drop('copy_batch_events');
        $this->artisan('contacts:channel-schema-repair', ['--apply' => true, '--backup-confirmed' => true])
            ->expectsOutputToContain('Recorded migration has missing evidence table')->assertFailed();
        $this->assertFalse(Schema::hasTable('copy_batch_events'));
    }
}
