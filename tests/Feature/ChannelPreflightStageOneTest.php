<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactCopyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChannelPreflightStageOneTest extends TestCase
{
    use RefreshDatabase;

    public function test_dynamic_assignments_pivots_primary_fallback_and_held_batches_are_checked_without_writes(): void
    {
        $teams = [Team::create(['name' => fake()->company()]), Team::create(['name' => fake()->company()])];
        foreach (User::allMarketingChannels() as $channel) {
            User::factory()->create(['role' => 'leader', 'team_id' => $teams[0]->id, 'marketing_channel' => $channel]);
        }
        User::factory()->create(['role' => 'leader', 'team_id' => $teams[0]->id, 'marketing_channel' => null]);
        $assistant = User::factory()->create(['role' => 'sub_leader', 'team_id' => null, 'marketing_channel' => 'toploker']);
        $assistant->teams()->sync(array_map(fn ($team) => $team->id, $teams));
        User::factory()->create(['role' => 'sub_leader', 'team_id' => $teams[1]->id, 'marketing_channel' => 'topmatch']);
        $leader = User::where('role', 'leader')->firstOrFail();
        $phone = fake()->unique()->numerify('628##########');
        $contact = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $teams[0]->id, 'period_key' => Contact::activePeriodKey()]);
        app(ContactCopyService::class)->prepare($leader, (string) Str::uuid(), [$contact->id]);
        $before = $this->snapshot();
        $this->artisan('contacts:channel-preflight')->expectsOutput('Batch unresolved: 1')->assertSuccessful();
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_invalid_actual_assignments_unassigned_stock_and_invalid_phone_are_reported_without_repair(): void
    {
        User::factory()->create(['role' => 'leader', 'team_id' => null, 'marketing_channel' => 'invalid']);
        User::factory()->create(['role' => 'sub_leader', 'team_id' => null, 'marketing_channel' => 'toploker']);
        $contact = Contact::create(['phone' => 'invalid', 'normalized_phone' => 'invalid', 'team_id' => null, 'period_key' => Contact::activePeriodKey()]);
        $before = $this->snapshot();
        $this->artisan('contacts:channel-preflight')->expectsOutputToContain('Marketing Utama tanpa tim/channel valid: 1')
            ->expectsOutputToContain('Asisten tanpa penugasan valid (pivot atau fallback primary): 1')
            ->expectsOutput('contacts tanpa tim: 1 | ID '.$contact->id)->expectsOutput('Format nomor aktif tidak valid: 1 | ID '.$contact->id)->assertFailed();
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_missing_migration_and_dedup_trigger_are_reported_without_running_migrations(): void
    {
        DB::table('migrations')->where('migration', '2026_12_17_000001_add_copy_attempts_and_review')->delete();
        DB::unprepared('DROP TRIGGER contacts_reserve_phone');
        $this->artisan('contacts:channel-preflight')->expectsOutput('Migration 2026_12_17_000001_add_copy_attempts_and_review: 1')->expectsOutput('Trigger deduplikasi global: 1')->assertFailed();
        $this->assertDatabaseMissing('migrations', ['migration' => '2026_12_17_000001_add_copy_attempts_and_review']);
    }

    public function test_broken_reservation_is_reported_and_not_reconciled(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $leader = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'kerja_malam']);
        $phone = fake()->unique()->numerify('628##########');
        $contact = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $team->id, 'period_key' => Contact::activePeriodKey()]);
        app(ContactCopyService::class)->prepare($leader, (string) Str::uuid(), [$contact->id]);
        DB::table('team_contact_claims')->delete();
        $before = $this->snapshot();
        $this->artisan('contacts:channel-preflight')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'teams', 'team_user', 'contacts', 'contact_copy_batches', 'contact_copy_items', 'team_contact_claims', 'copy_batch_events', 'marketing_activities', 'contact_phone_reservations', 'migrations'] as $table) {
            $snapshot[$table] = DB::table($table)->get()->toArray();
        }

        return $snapshot;
    }
}
