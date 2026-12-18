<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CopyAttemptMigrationStageOneTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrade_holds_old_prepared_batches_without_releasing_stock_or_rewriting_snapshots(): void
    {
        $migration = require database_path('migrations/2026_12_17_000001_add_copy_attempts_and_review.php');
        $migration->down();
        $team = Team::create(['name' => fake()->company()]);
        $actor = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'topmatch']);
        $phone = fake()->unique()->numerify('628##########');
        $contact = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $team->id, 'period_key' => Contact::activePeriodKey()]);
        $batch = ContactCopyBatch::create(['id' => (string) Str::uuid(), 'user_id' => $actor->id, 'actor_id' => $actor->id,
            'actor_name' => $actor->name, 'team_id' => $team->id, 'marketing_channel' => 'topmatch', 'status' => 'prepared']);
        $batch->items()->create(['original_contact_id' => $contact->id, 'phone' => $phone, 'normalized_phone' => $phone]);
        DB::table('team_contact_claims')->insert(['team_id' => $team->id, 'normalized_phone' => $phone, 'batch_id' => $batch->id]);
        $contact->update(['pending_copy_batch_id' => $batch->id]);
        $completed = ContactCopyBatch::create(['id' => (string) Str::uuid(), 'user_id' => $actor->id, 'actor_id' => $actor->id,
            'actor_name' => $actor->name, 'team_id' => $team->id, 'marketing_channel' => 'toploker', 'status' => 'completed', 'copied_at' => now()]);
        $before = [];
        foreach (['contacts', 'contact_copy_items', 'team_contact_claims', 'users', 'marketing_activities'] as $table) {
            $before[$table] = DB::table($table)->get()->toArray();
        }
        $batchBefore = $batch->getAttributes();
        $completedBefore = $completed->getAttributes();
        $trigger = DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('copy_batch_events', 1);
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->get()->toArray(), $table);
        }
        foreach ($batchBefore as $key => $value) {
            $this->assertEquals($value, $batch->fresh()->getAttributes()[$key], $key);
        }
        foreach ($completedBefore as $key => $value) {
            $this->assertEquals($value, $completed->fresh()->getAttributes()[$key], $key);
        }
        $this->assertTrue($batch->fresh()->clipboard_uncertain);
        $this->assertTrue($batch->fresh()->needs_review);
        $this->assertFalse($completed->fresh()->clipboard_uncertain);
        $this->assertDatabaseHas('copy_batch_events', ['batch_id' => $batch->id, 'actor_id' => $actor->id, 'event' => 'legacy_batch_held']);
        $this->assertSame($trigger, DB::table('sqlite_master')->where('name', 'contacts_reserve_phone')->value('sql'));
        try {
            $migration->down();
            $this->fail('Rollback must preserve audit evidence.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('evidence exists', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('copy_batch_events'));
        $this->assertDatabaseHas('team_contact_claims', ['batch_id' => $batch->id]);
    }
}
