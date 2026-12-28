<?php

namespace Tests\Feature\Leader;

use App\Models\Contact;
use App\Models\ContactChannelHistory;
use App\Models\ContactCopyBatch;
use App\Models\ContactHistory;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\LegacyActivityPreserver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeamContactCopyTest extends TestCase
{
    use RefreshDatabase;

    private int $phoneSequence = 0;

    private function leader(Team $team, string $channel = 'toploker'): User
    {
        return User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => $channel]);
    }

    private function contact(?Team $team, array $attributes = []): Contact
    {
        $phone = '6281234'.str_pad((string) ++$this->phoneSequence, 6, '0', STR_PAD_LEFT);

        return Contact::create(array_replace([
            'phone' => $phone, 'normalized_phone' => $phone, 'contact_name' => 'Perusahaan '.$phone,
            'city' => 'Solo', 'period_key' => Contact::activePeriodKey(), 'team_id' => $team?->id,
            'marketing_channel' => 'toploker', 'status' => Contact::STATUS_UNCONTACTED,
        ], $attributes));
    }

    private function prepare(User $actor, array $ids, ?string $requestId = null)
    {
        return $this->actingAs($actor)->postJson(route('leader.contacts.copy.prepare'), [
            'request_id' => $requestId ?? (string) Str::uuid(), 'contact_ids' => $ids,
        ]);
    }

    private function complete(User $actor, string $batch)
    {
        $stored = ContactCopyBatch::findOrFail($batch);
        $attemptId = $stored->completed_attempt_id ?? (string) Str::uuid();
        if ($stored->status === 'prepared' && (int) $stored->user_id === (int) $actor->id) {
            $this->actingAs($actor)->postJson(route('leader.contacts.copy.start', $batch), ['attempt_id' => $attemptId])->assertOk();
        }

        return $this->actingAs($actor)->postJson(route('leader.contacts.copy.complete', $batch), ['copied_at' => $stored->copied_at?->toIso8601String() ?? now()->toIso8601String(), 'attempt_id' => $attemptId]);
    }

    public function test_all_channels_see_identical_team_stock_from_every_source_but_never_other_teams(): void
    {
        $team = Team::create(['name' => 'Shared']);
        $other = Team::create(['name' => 'Other']);
        $own = collect(User::allMarketingChannels())->map(fn ($channel) => $this->contact($team, ['marketing_channel' => $channel]));
        $outside = $this->contact($other);
        $unassigned = $this->contact(null);
        foreach (User::allMarketingChannels() as $channel) {
            $leader = $this->leader($team, $channel);
            $this->actingAs($leader)->get(route('leader.contacts.index'))->assertOk()
                ->assertViewHas('contacts', fn ($rows) => $rows->pluck('id')->sort()->values()->all() === $own->pluck('id')->sort()->values()->all())
                ->assertDontSee($outside->contact_name)->assertDontSee($unassigned->contact_name);
            $this->prepare($leader, [$outside->id])->assertNotFound();
            $this->get(route('leader.contacts.whatsapp', $outside))->assertNotFound();
            $this->patchJson(route('leader.contacts.status', $outside), ['is_contacted' => true])->assertNotFound();
            $this->patchJson(route('leader.contacts.bulk-status'), ['contact_ids' => [$outside->id]])->assertNotFound();
        }
    }

    public function test_each_channel_copy_locks_the_number_for_every_other_channel_and_only_credits_the_actor(): void
    {
        foreach (User::allMarketingChannels() as $channel) {
            $team = Team::create(['name' => 'Team '.$channel]);
            $actor = $this->leader($team, $channel);
            $contact = $this->contact($team);
            $untouched = $this->contact($team);
            $batch = $this->prepare($actor, [$contact->id])->assertOk()->json('batch_id');
            $this->assertFalse($contact->fresh()->is_contacted);
            $this->assertSame(0, MarketingActivity::where('source', 'clipboard_copy')->where('team_id', $team->id)->count());
            $this->complete($actor, $batch)->assertOk()->assertJsonPath('status', 'completed');
            $this->assertTrue($contact->fresh()->is_contacted);
            $this->assertFalse($untouched->fresh()->is_contacted);
            $this->get(route('leader.contacts.index'))->assertOk()
                ->assertSee($contact->contact_name)
                ->assertSee('<span class="shared-status contacted-badge">Sudah Dihubungi</span>', false)
                ->assertSee($untouched->contact_name);
            $this->get(route('leader.contacts.index', ['status' => 'uncontacted']))->assertOk()
                ->assertDontSee($contact->contact_name)
                ->assertSee($untouched->contact_name);
            $this->assertDatabaseHas('marketing_activities', [
                'original_contact_id' => $contact->id, 'team_id' => $team->id,
                'user_id' => $actor->id, 'marketing_channel' => $channel, 'source' => 'clipboard_copy',
            ]);
            $this->actingAs($actor)->get(route('leader.dashboard.legacy'))->assertOk()
                ->assertViewHas('mainTargetData', fn ($target) => $target['contacted'] === 1 && $target['target'] === $actor->getDailyTarget());
            foreach (User::allMarketingChannels() as $otherChannel) {
                $peer = $this->leader($team, $otherChannel);
                $this->prepare($peer, [$contact->id])->assertConflict();
                $this->actingAs($peer)->get(route('leader.dashboard.legacy'))->assertOk()
                    ->assertViewHas('mainTargetData', fn ($target) => $target['contacted'] === 0);
            }
        }
    }

    public function test_reservation_blocks_interleaved_claims_and_retry_is_idempotent(): void
    {
        $team = Team::create(['name' => 'Concurrent']);
        $a = $this->leader($team);
        $b = $this->leader($team, 'topmatch');
        $contact = $this->contact($team);
        $id = (string) Str::uuid();
        $first = $this->prepare($a, [$contact->id], $id)->assertOk()->json();
        $this->prepare($b, [$contact->id])->assertConflict();
        $this->prepare($a, [$contact->id], $id)->assertOk()->assertJsonPath('text', $first['text']);
        $this->complete($a, $id)->assertOk();
        $firstTime = MarketingActivity::first()->occurred_at->toIso8601String();
        $this->travel(1)->day();
        $this->complete($a, $id)->assertOk();
        $this->assertSame(1, MarketingActivity::count());
        $this->assertSame($firstTime, MarketingActivity::first()->occurred_at->toIso8601String());
        $this->assertSame(1, ContactCopyBatch::count());
    }

    public function test_clipboard_failure_can_cancel_without_status_or_target_and_stock_can_then_be_copied(): void
    {
        $team = Team::create(['name' => 'Failure']);
        $actor = $this->leader($team);
        $contact = $this->contact($team);
        $id = $this->prepare($actor, [$contact->id])->assertOk()->json('batch_id');
        $this->actingAs($actor)->postJson(route('leader.contacts.copy.cancel', $id))->assertOk();
        $this->postJson(route('leader.contacts.copy.cancel', $id))->assertOk();
        $this->assertFalse($contact->fresh()->is_contacted);
        $this->assertNull($contact->fresh()->pending_copy_batch_id);
        $this->assertDatabaseCount('team_contact_claims', 0);
        $this->assertDatabaseCount('marketing_activities', 0);
        $this->complete($actor, $id)->assertConflict();
        $this->prepare($actor, [$contact->id])->assertOk();
    }

    public function test_batch_ids_cannot_be_reused_for_other_contacts_or_other_users(): void
    {
        $team = Team::create(['name' => 'Bound']);
        $actor = $this->leader($team);
        $other = $this->leader($team, 'kerja_malam');
        $one = $this->contact($team);
        $two = $this->contact($team);
        $id = $this->prepare($actor, [$one->id])->assertOk()->json('batch_id');
        $this->prepare($actor, [$two->id], $id)->assertConflict();
        $this->prepare($other, [$one->id], $id)->assertNotFound();
        $this->complete($other, $id)->assertNotFound();
        $this->actingAs($other)->postJson(route('leader.contacts.copy.cancel', $id))->assertNotFound();
    }

    public function test_mixed_team_bulk_is_atomic_and_manual_status_cannot_bypass_copy_or_reset_it(): void
    {
        $team = Team::create(['name' => 'One']);
        $other = Team::create(['name' => 'Two']);
        $actor = $this->leader($team);
        $own = $this->contact($team);
        $outside = $this->contact($other);
        $this->prepare($actor, [$own->id, $outside->id])->assertNotFound();
        $this->assertDatabaseCount('contact_copy_batches', 0);
        $this->assertNull($own->fresh()->pending_copy_batch_id);
        $this->actingAs($actor)->patchJson(route('leader.contacts.status', $own), ['is_contacted' => true])->assertConflict();
        $batch = $this->prepare($actor, [$own->id])->assertOk()->json('batch_id');
        $this->complete($actor, $batch)->assertOk();
        $this->actingAs($actor)->patchJson(route('leader.contacts.status', $own), ['is_contacted' => false])->assertConflict();
        $this->assertTrue($own->fresh()->is_contacted);
    }

    public function test_legacy_channel_status_is_locked_preserved_and_not_mistaken_for_verified_copy(): void
    {
        $team = Team::create(['name' => 'Legacy']);
        $actor = $this->leader($team, 'topmatch');
        $contact = $this->contact($team);
        ContactChannelHistory::setContactedForChannel($contact, $actor, true, 'topmatch');
        ContactChannelHistory::setContactedForChannel($contact, $actor, false, 'kerja_malam');
        app(LegacyActivityPreserver::class)->preserve();
        app(LegacyActivityPreserver::class)->preserve();
        $this->assertDatabaseCount('marketing_activities', 2);
        $this->assertFalse($contact->fresh()->is_contacted); // Original evidence is not rewritten.
        $this->prepare($actor, [$contact->id])->assertConflict();
        $this->actingAs($actor)->get(route('leader.contacts.index', ['status' => 'contacted']))->assertOk()->assertSee('Perlu tinjauan status lama');
        $this->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($target) => $target['contacted'] === 0);
        $this->artisan('contacts:archive-monthly', ['--period' => Contact::activePeriodKey()])->assertSuccessful();
        $this->assertDatabaseCount('contact_channel_histories', 2);
        $this->assertDatabaseHas('contact_channel_histories', ['contact_id' => null, 'original_contact_id' => $contact->id, 'marketing_channel' => 'topmatch', 'is_contacted' => true]);
        $this->assertDatabaseCount('marketing_activities', 2);
        $this->assertDatabaseHas('contact_histories', ['contact_id' => $contact->id, 'is_contacted' => false]);
        $this->get(route('leader.history.index'))->assertOk()->assertSee($actor->name)->assertSee('topmatch');
    }

    public function test_archive_preserves_completed_copy_and_skips_unresolved_reservations(): void
    {
        $team = Team::create(['name' => 'Archive']);
        $actor = $this->leader($team, 'kerja_malam');
        $done = $this->contact($team);
        $pending = $this->contact($team);
        $batch = $this->prepare($actor, [$done->id])->assertOk()->json('batch_id');
        $this->complete($actor, $batch)->assertOk();
        $pendingBatch = $this->prepare($actor, [$pending->id])->assertOk()->json('batch_id');
        $period = Contact::activePeriodKey();
        $this->travel(1)->month();
        $this->artisan('contacts:archive-monthly')->assertSuccessful();
        $this->assertDatabaseMissing('contacts', ['id' => $done->id]);
        $this->assertDatabaseHas('contacts', ['id' => $pending->id, 'pending_copy_batch_id' => $pendingBatch]);
        $this->assertDatabaseHas('contact_histories', ['contact_id' => $done->id, 'is_contacted' => true]);
        $this->assertDatabaseCount('marketing_activities', 1);
        $this->complete($actor, $pendingBatch)->assertOk();
        $this->actingAs($actor)->get(route('leader.activities.index'))->assertOk()->assertSee('kerja_malam');
        $this->assertSame($period, ContactHistory::first()->archive_period);
    }

    public function test_export_dashboard_and_activity_reports_are_team_scoped_and_copy_totals_match(): void
    {
        $team = Team::create(['name' => 'Report']);
        $other = Team::create(['name' => 'Private']);
        $actor = $this->leader($team, 'topmatch');
        $outsideActor = $this->leader($other);
        $contact = $this->contact($team, ['marketing_channel' => 'kerja_malam']);
        $outside = $this->contact($other);
        foreach ([[$actor, $contact], [$outsideActor, $outside]] as [$who, $row]) {
            $id = $this->prepare($who, [$row->id])->assertOk()->json('batch_id');
            $this->complete($who, $id)->assertOk();
        }
        $this->actingAs($actor)->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('stats', fn ($s) => $s['contacts'] === 1 && $s['contacted'] === 1);
        $csv = $this->get(route('leader.contacts.export', ['status' => 'all']))->assertOk()->streamedContent();
        $this->assertStringContainsString($contact->contact_name, $csv);
        $this->assertStringNotContainsString($outside->contact_name, $csv);
        $this->assertStringContainsString('****'.substr($contact->phone, -4), $csv);
        $this->get(route('leader.activities.index', ['team_id' => $other->id]))->assertOk()->assertDontSee($outsideActor->name);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('superadmin.contacts.index'))->assertOk()
            ->assertViewHas('summaryLeaders', fn ($leaders) => $leaders->firstWhere('id', $actor->id)->contacted_contacts_count === 1);
        $this->get(route('dashboard'))->assertOk()->assertViewHas('topmatchComparisonData', fn ($rows) => $rows->sum('contacted') === 1);
    }

    public function test_a_leader_without_a_team_or_an_assistant_cannot_claim_stock(): void
    {
        $team = Team::create(['name' => 'Authorized']);
        $contact = $this->contact($team);
        $unassigned = User::factory()->create(['role' => 'leader', 'team_id' => null, 'marketing_channel' => 'topmatch']);
        $this->prepare($unassigned, [$contact->id])->assertForbidden();
        $assistant = User::factory()->create(['role' => 'sub_leader', 'team_id' => $team->id]);
        $this->prepare($assistant, [$contact->id])->assertForbidden();
    }

    public function test_same_phone_cannot_be_claimed_twice_after_re_registration_but_registration_rule_still_allows_it(): void
    {
        $team = Team::create(['name' => 'Phone identity']);
        $actor = $this->leader($team);
        $contact = $this->contact($team);
        $id = $this->prepare($actor, [$contact->id])->assertOk()->json('batch_id');
        $this->complete($actor, $id)->assertOk();
        $this->travel(7)->days();
        $again = $this->contact($team, ['phone' => $contact->phone, 'normalized_phone' => $contact->normalized_phone]);
        $this->prepare($actor, [$again->id])->assertConflict();
        $this->assertSame(2, Contact::count());
        $this->assertSame(1, MarketingActivity::count());
    }

    public function test_database_activity_constraint_prevents_duplicate_copy_even_after_retry(): void
    {
        $team = Team::create(['name' => 'Constraint']);
        $actor = $this->leader($team);
        $contact = $this->contact($team);
        $batch = $this->prepare($actor, [$contact->id])->assertOk()->json('batch_id');
        $this->complete($actor, $batch)->assertOk();
        $row = DB::table('marketing_activities')->first();
        $data = (array) $row;
        unset($data['id']);
        $this->expectException(QueryException::class);
        DB::table('marketing_activities')->insert($data);
    }

    public function test_conflicting_legacy_columns_are_held_for_review_without_overwriting_the_evidence(): void
    {
        $team = Team::create(['name' => 'Conflicting columns']);
        $actor = $this->leader($team);
        $contact = $this->contact($team, ['status' => Contact::STATUS_CONTACTED, 'is_contacted' => false, 'contacted_at' => now()]);
        app(LegacyActivityPreserver::class)->preserve();
        $this->prepare($actor, [$contact->id])->assertConflict();
        $this->assertFalse($contact->fresh()->is_contacted);
        $this->assertDatabaseHas('marketing_activities', ['original_contact_id' => $contact->id, 'is_contacted' => false, 'review_required' => true]);
        $this->actingAs($actor)->get(route('leader.contacts.index', ['status' => 'all']))->assertOk()->assertSee('Perlu tinjauan status lama');
        $this->artisan('contacts:archive-monthly', ['--period' => Contact::activePeriodKey()])->assertSuccessful();
        $this->assertDatabaseHas('contact_histories', ['contact_id' => $contact->id, 'status' => Contact::STATUS_CONTACTED, 'is_contacted' => false]);
    }

    public function test_activity_and_original_channel_history_survive_account_deletion_and_archive(): void
    {
        $team = Team::create(['name' => 'Retained actor']);
        $actor = $this->leader($team, 'topmatch');
        $legacy = $this->contact($team);
        ContactChannelHistory::setContactedForChannel($legacy, $actor, true, 'topmatch');
        app(LegacyActivityPreserver::class)->preserve();
        $new = $this->contact($team);
        $batch = $this->prepare($actor, [$new->id])->assertOk()->json('batch_id');
        $this->complete($actor, $batch)->assertOk();
        $actorId = $actor->id;
        $actorName = $actor->name;
        $actor->delete();
        $this->assertDatabaseHas('marketing_activities', ['source' => 'clipboard_copy', 'actor_id' => $actorId, 'user_id' => null, 'actor_name' => $actorName]);
        $this->assertDatabaseHas('contact_channel_histories', ['marketing_user_id' => null, 'original_marketing_user_id' => $actorId]);
        $this->artisan('contacts:archive-monthly', ['--period' => Contact::activePeriodKey()])->assertSuccessful();
        $this->assertDatabaseCount('marketing_activities', 2);
        $this->assertDatabaseHas('contact_channel_histories', ['contact_id' => null, 'original_contact_id' => $legacy->id, 'original_marketing_user_id' => $actorId]);
    }

    public function test_target_is_daily_and_delayed_confirmation_uses_the_original_success_date(): void
    {
        $this->travelTo(now()->setTime(23, 59, 50));
        $team = Team::create(['name' => 'Daily']);
        $actor = $this->leader($team, 'kerja_malam');
        $contact = $this->contact($team);
        $batch = $this->prepare($actor, [$contact->id])->assertOk()->json('batch_id');
        $attemptId = (string) Str::uuid();
        $this->actingAs($actor)->postJson(route('leader.contacts.copy.start', $batch), ['attempt_id' => $attemptId])->assertOk();
        $copiedAt = now()->toIso8601String();
        $this->travel(20)->seconds();
        $this->actingAs($actor)->postJson(route('leader.contacts.copy.complete', $batch), ['copied_at' => $copiedAt, 'attempt_id' => $attemptId])->assertOk();
        $this->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($target) => $target['contacted'] === 0);
        $this->assertSame(1, MarketingActivity::whereDate('occurred_at', now()->subDay()->toDateString())->count());
        $this->assertSame('kerja_malam', MarketingActivity::first()->marketing_channel);
    }

    public function test_inactive_period_is_inaccessible_to_every_live_action_and_archive_visibility_remains_team_scoped(): void
    {
        $team = Team::create(['name' => 'History own']);
        $other = Team::create(['name' => 'History other']);
        $old = $this->contact($team, ['period_key' => now()->subMonth()->format('Y-m'), 'marketing_channel' => 'kerja_malam']);
        $outside = $this->contact($other, ['period_key' => now()->subMonth()->format('Y-m')]);
        foreach (User::allMarketingChannels() as $channel) {
            $actor = $this->leader($team, $channel);
            $this->prepare($actor, [$old->id])->assertNotFound();
            $this->actingAs($actor)->get(route('leader.contacts.whatsapp', $old))->assertNotFound();
            $this->patchJson(route('leader.contacts.status', $old), ['is_contacted' => true])->assertNotFound();
            $this->patchJson(route('leader.contacts.bulk-status'), ['contact_ids' => [$old->id]])->assertNotFound();
        }
        $this->artisan('contacts:archive-monthly')->assertSuccessful();
        foreach (User::allMarketingChannels() as $channel) {
            $actor = $this->leader($team, $channel);
            $this->actingAs($actor)->get(route('leader.history.index'))->assertOk()
                ->assertViewHas('histories', fn ($rows) => $rows->count() === 1 && $rows->first()->contact_id === $old->id)
                ->assertDontSee($outside->contact_name);
        }
    }
}
