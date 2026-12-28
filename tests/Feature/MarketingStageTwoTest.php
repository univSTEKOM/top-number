<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\CopyBatchEvent;
use App\Models\MarketingActivity;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactCopyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketingStageTwoTest extends TestCase
{
    use RefreshDatabase;

    private function leader(?string $channel = 'toploker', ?Team $team = null): User
    {
        $team ??= Team::create(['name' => fake()->unique()->company()]);

        return User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => $channel]);
    }

    private function contact(User $owner, array $attributes = []): Contact
    {
        $phone = fake()->unique()->numerify('628##########');

        return Contact::unguarded(fn () => Contact::create($attributes + ['team_id' => $owner->team_id, 'phone' => $phone, 'normalized_phone' => $phone,
            'period_key' => Contact::activePeriodKey(), 'contact_name' => fake()->company()]));
    }

    private function activity(User $actor, string $channel, int $team, array $extra = []): MarketingActivity
    {
        return MarketingActivity::create($extra + ['activity_key' => (string) Str::uuid(), 'source' => 'clipboard_copy',
            'actor_id' => $actor->id, 'actor_name' => $actor->name, 'user_id' => $actor->id, 'team_id' => $team,
            'marketing_channel' => $channel, 'phone' => fake()->unique()->numerify('628##########'), 'is_contacted' => true, 'occurred_at' => now()]);
    }

    public function test_invalid_channel_is_denied_on_every_marketing_entry_point_and_service_scope(): void
    {
        $leader = $this->leader('invalid');
        $source = $this->leader();
        $contact = $this->contact($leader);
        $request = NumberRequest::create(['requester_id' => $source->id, 'requester_team_id' => $source->team_id,
            'recipient_team_id' => $leader->team_id, 'amount' => 1, 'status' => 'pending']);
        $this->actingAs($leader);
        foreach (['dashboard', 'leader.contacts.index', 'leader.contacts.export', 'leader.history.index', 'leader.activities.index', 'leader.activities.export', 'leader.requests.index'] as $route) {
            $this->getJson(route($route))->assertForbidden();
        }
        $this->getJson(route('leader.contacts.whatsapp', $contact))->assertForbidden();
        $this->patchJson(route('leader.contacts.status', $contact), [])->assertForbidden();
        $this->patchJson(route('leader.contacts.bulk-status'), ['contact_ids' => [$contact->id]])->assertForbidden();
        $this->postJson(route('leader.requests.store'), ['recipient_team_id' => $source->team_id, 'amount' => 1])->assertForbidden();
        foreach (['approve', 'reject'] as $action) {
            $this->patchJson(route('leader.requests.'.$action, $request))->assertForbidden();
        }
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => (string) Str::uuid(), 'contact_ids' => [$contact->id]])->assertForbidden();
        $batch = (string) Str::uuid();
        foreach (['start', 'failed', 'complete', 'cancel'] as $action) {
            $this->postJson(route('leader.contacts.copy.'.$action, $batch), ['attempt_id' => (string) Str::uuid()])->assertForbidden();
        }
        $this->getJson(route('leader.contacts.copy.state', $batch))->assertForbidden();
        $this->assertSame(0, Contact::activeTeamStock($leader)->count());
        $this->assertDatabaseCount('marketing_activities', 0);
    }

    public function test_valid_channels_and_explicit_legacy_null_share_stock_but_not_other_teams(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $source = $this->leader();
        $own = $this->contact($this->leader('toploker', $team));
        $outside = $this->contact($source);
        foreach ([null, ...User::allMarketingChannels()] as $channel) {
            $leader = $this->leader($channel, $team);
            $this->actingAs($leader)->get(route('leader.contacts.index'))->assertOk()->assertSee($own->contact_name)->assertDontSee($outside->contact_name);
            $this->get(route('leader.dashboard.legacy'))->assertOk();
            $this->get(route('leader.activities.index'))->assertOk();
            $this->get(route('leader.requests.index'))->assertOk();
            $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => (string) Str::uuid(), 'contact_ids' => [$outside->id]])->assertNotFound();
        }
    }

    public function test_only_truly_available_stock_blocks_requests_in_all_channels(): void
    {
        foreach (User::allMarketingChannels() as $channel) {
            $leader = $this->leader($channel);
            $source = $this->leader();
            $reserved = $this->contact($leader);
            app(ContactCopyService::class)->prepare($leader, (string) Str::uuid(), [$reserved->id]);
            $this->contact($leader, ['phone' => 'invalid', 'normalized_phone' => 'invalid-'.Str::uuid()]);
            $this->actingAs($leader)->get(route('leader.requests.index'))->assertOk()->assertViewHas('stockAvailability', fn ($data) => $data['available'] === 0 && $data['uncontacted'] === 2);
            $this->postJson(route('leader.requests.store'), ['recipient_team_id' => $source->team_id, 'amount' => 1])->assertOk();
            $this->contact($leader);
            $this->postJson(route('leader.requests.store'), ['recipient_team_id' => $source->team_id, 'amount' => 1])->assertUnprocessable();
        }
        $this->assertDatabaseCount('number_requests', 3);
    }

    public function test_phone_level_reservation_has_identical_status_in_list_and_export(): void
    {
        foreach (User::allMarketingChannels() as $channel) {
            $leader = $this->leader($channel);
            $first = $this->contact($leader, ['created_at' => now()->subDays(8), 'updated_at' => now()->subDays(8)]);
            $repeat = $this->contact($leader, ['phone' => $first->phone, 'normalized_phone' => $first->phone]);
            app(ContactCopyService::class)->prepare($leader, (string) Str::uuid(), [$first->id]);
            $this->assertNull($repeat->fresh()->pending_copy_batch_id);
            $this->actingAs($leader)->get(route('leader.contacts.index'))->assertOk()->assertViewHas('contacts', fn ($rows) => $rows->firstWhere('id', $repeat->id)->stockStatusLabel() === 'Sedang dicopy');
            $csv = $this->get(route('leader.contacts.export'))->assertOk()->streamedContent();
            $this->assertSame(2, substr_count($csv, 'Sedang dicopy'));
        }
    }

    public function test_historical_rankings_distinguish_deleted_same_name_accounts_and_reassigned_accounts(): void
    {
        $actor = $this->leader('toploker');
        $oldTeam = $actor->team_id;
        $this->activity($actor, 'toploker', $oldTeam);
        $deleted = [];
        for ($i = 0; $i < 2; $i++) {
            $old = $this->leader('topmatch');
            $old->update(['name' => 'Same historical name']);
            $this->activity($old, 'topmatch', $old->team_id);
            $deleted[] = $old->id;
            $old->delete();
        }
        $actor->update(['name' => 'New configured name', 'marketing_channel' => 'kerja_malam', 'team_id' => Team::create(['name' => fake()->company()])->id]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('meta', fn ($meta) => $meta['top_leader']->actor_id === $actor->id && $meta['top_leader']->contacts_handled_count === 1)
            ->assertViewHas('topmatchComparisonData', fn ($rows) => $rows->count() === 2 && $rows->pluck('identity')->sort()->values()->all() === collect($deleted)->map(fn ($id) => 'actor:'.$id)->sort()->values()->all());
        $this->get(route('superadmin.activities.index', ['channel' => 'topmatch']))->assertOk()->assertViewHas('summaries', fn ($rows) => $rows->count() === 2);
        $csv = $this->get(route('superadmin.activities.export', ['channel' => 'topmatch']))->assertOk()->streamedContent();
        foreach ($deleted as $id) {
            $this->assertStringContainsString('actor:'.$id, $csv);
        }
        $this->assertDatabaseHas('marketing_activities', ['actor_id' => $actor->id, 'team_id' => $oldTeam, 'marketing_channel' => 'toploker']);
        $this->actingAs($actor)->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['contacted'] === 0);
    }

    public function test_dashboard_stock_cohort_is_separate_from_copy_activity_and_selected_month_is_respected(): void
    {
        $leader = $this->leader();
        $this->contact($leader);
        $this->contact($leader, ['is_contacted' => true, 'status' => Contact::STATUS_CONTACTED]);
        $this->activity($leader, 'toploker', $leader->team_id, ['occurred_at' => now()->subMonth()]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $month = now()->subMonthsNoOverflow(3)->format('Y-m');
        $this->actingAs($admin)->get(route('dashboard', ['leader_chart_month' => $month]))->assertOk()
            ->assertViewHas('monthlyTotalsData', fn ($rows) => $rows->last()['key'] === $month);
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('monthlyTotalsData', fn ($rows) => $rows->last()['input_total'] === 2
                && $rows->last()['contacted_total'] === 1 && $rows->sum('contacted_total') === 1)
            ->assertViewHas('teamComparisonData', function ($rows) use ($leader) {
                $row = $rows->firstWhere('team_id', $leader->team_id);

                return $row['total'] === 2 && $row['contacted'] === 1 && $row['uncontacted'] === 1 && $row['copies'] === 0;
            });
    }

    public function test_copy_timestamp_midnight_and_delayed_retries_keep_snapshot_date_in_all_channels(): void
    {
        foreach (User::allMarketingChannels() as $channel) {
            $this->travelTo(Carbon::parse('2026-12-16 23:59:58', config('app.timezone')));
            $leader = $this->leader($channel);
            $contact = $this->contact($leader);
            $batch = (string) Str::uuid();
            $attempt = (string) Str::uuid();
            $this->actingAs($leader)->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $batch, 'contact_ids' => [$contact->id]])->assertOk();
            $this->postJson(route('leader.contacts.copy.start', $batch), ['attempt_id' => $attempt])->assertOk();
            $this->travelTo(Carbon::parse('2026-12-17 00:00:02', config('app.timezone')));
            $time = Carbon::parse('2026-12-17 00:00:00.300', config('app.timezone'))->toISOString();
            $payload = ['attempt_id' => $attempt, 'copied_at' => $time, 'timing' => ['method' => 'server_midpoint_monotonic',
                'round_trip_ms' => 2000, 'server_processing_ms' => 0, 'elapsed_after_response_ms' => 1300, 'uncertainty_ms' => 1001]];
            $this->postJson(route('leader.contacts.copy.complete', $batch), $payload)->assertOk();
            $activity = MarketingActivity::where('batch_id', $batch)->firstOrFail();
            $this->assertSame('2026-12-17', $activity->occurred_at->toDateString());
            $before = $activity->getAttributes();
            $this->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['contacted'] === 1 && $data['target'] === $leader->getDailyTarget());
            $this->postJson(route('leader.contacts.copy.complete', $batch), ['copied_at' => Carbon::parse($time)->addMilliseconds(100)->toISOString()] + $payload)->assertConflict();
            $this->travelTo(Carbon::parse('2026-12-18 12:00:00', config('app.timezone')));
            for ($i = 0; $i < 3; $i++) {
                $this->postJson(route('leader.contacts.copy.complete', $batch), $payload)->assertOk();
            }
            $this->assertEquals($before, $activity->fresh()->getAttributes());
            $this->get(route('leader.activities.index', ['start_date' => '2026-12-17', 'end_date' => '2026-12-17', 'source' => 'clipboard_copy']))->assertOk()
                ->assertViewHas('activities', fn ($rows) => $rows->total() === 1);
            $this->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['contacted'] === 0);
            $event = CopyBatchEvent::where('batch_id', $batch)->where('event', 'copy_confirmed')->firstOrFail();
            $this->assertTrue($event->metadata['date_boundary_uncertain']);
            $this->assertSame($time, $event->metadata['reported_time']);
        }
        $this->travelBack();
    }

    public function test_unattributed_history_is_not_merged_by_null_identity_or_same_name(): void
    {
        $actor = $this->leader();
        for ($i = 0; $i < 2; $i++) {
            $this->activity($actor, 'toploker', $actor->team_id, ['actor_id' => null, 'user_id' => null, 'actor_name' => 'Unknown']);
        }
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertViewHas('leaderComparisonData', fn ($rows) => $rows->count() === 2 && $rows->pluck('identity')->unique()->count() === 2);
        $this->get(route('superadmin.activities.index'))->assertOk()->assertViewHas('summaries', fn ($rows) => $rows->count() === 2);
    }

    public function test_current_account_summary_does_not_relabel_previous_channel_and_admin_can_repair_invalid_assignment(): void
    {
        $actor = $this->leader();
        $this->activity($actor, 'toploker', $actor->team_id);
        $actor->update(['marketing_channel' => 'invalid']);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('superadmin.users.index'))->assertOk()->assertViewHas('invalidChannelLeaders', fn ($rows) => $rows->contains('id', $actor->id));
        $this->patch(route('superadmin.users.assign-team', $actor), ['team_id' => $actor->team_id, 'marketing_channel' => 'topmatch'])->assertSessionHasNoErrors();
        $this->get(route('superadmin.contacts.index'))->assertOk()->assertViewHas('summaryLeaders', fn ($rows) => $rows->firstWhere('id', $actor->id)->contacted_contacts_count === 0);
        $this->get(route('superadmin.activities.index', ['channel' => 'toploker']))->assertOk()->assertViewHas('summaries', fn ($rows) => $rows->first()->total === 1);
        $this->actingAs($actor->fresh())->get(route('leader.contacts.index'))->assertOk();
    }

    public function test_legacy_null_channel_copy_explicitly_uses_toploker_without_rewriting_account(): void
    {
        $actor = $this->leader(null);
        $contact = $this->contact($actor);
        $copy = app(ContactCopyService::class);
        $batch = $copy->prepare($actor, (string) Str::uuid(), [$contact->id]);
        $attempt = (string) Str::uuid();
        $copy->startAttempt($actor, $batch->id, $attempt);
        $copy->complete($actor, $batch->id, now()->toIso8601String(), $attempt);
        $this->assertDatabaseHas('marketing_activities', ['actor_id' => $actor->id, 'marketing_channel' => 'toploker', 'team_id' => $actor->team_id]);
        $this->assertNull($actor->fresh()->marketing_channel);
        $this->actingAs($actor)->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['contacted'] === 1 && $data['target'] === 300);
    }

    public function test_request_picker_and_backend_exclude_teams_with_only_invalid_channel_accounts(): void
    {
        $actor = $this->leader();
        $invalidSource = $this->leader('invalid');
        $this->actingAs($actor)->get(route('leader.requests.index'))->assertOk()->assertViewHas('teams', fn ($rows) => ! $rows->contains('id', $invalidSource->team_id));
        $this->postJson(route('leader.requests.store'), ['recipient_team_id' => $invalidSource->team_id, 'amount' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('number_requests', 0);
    }

    public function test_old_copy_with_live_user_reference_but_missing_actor_snapshot_is_not_lost_or_rewritten(): void
    {
        $actor = $this->leader();
        $activity = $this->activity($actor, 'toploker', $actor->team_id, ['actor_id' => null]);
        $this->actingAs($actor)->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['contacted'] === 1);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('superadmin.contacts.index'))->assertOk()->assertViewHas('summaryLeaders', fn ($rows) => $rows->firstWhere('id', $actor->id)->contacted_contacts_count === 1);
        $this->assertNull($activity->fresh()->actor_id);
    }

    public function test_raw_phone_must_exactly_match_canonical_phone_and_admin_list_shows_the_same_reservation_status(): void
    {
        $actor = $this->leader();
        $phone = fake()->unique()->numerify('628##########');
        $invalid = $this->contact($actor, ['phone' => $phone.' ', 'normalized_phone' => $phone]);
        $this->assertFalse($invalid->isCanonicalPhone());
        $this->assertSame(0, Contact::activeTeamStock($actor)->availableForCopy()->count());
        $this->actingAs($actor)->postJson(route('leader.contacts.copy.prepare'), ['request_id' => (string) Str::uuid(), 'contact_ids' => [$invalid->id]])->assertUnprocessable();
        $valid = $this->contact($actor);
        app(ContactCopyService::class)->prepare($actor, (string) Str::uuid(), [$valid->id]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('superadmin.contacts.index'))->assertOk()->assertSee('Sedang dicopy')->assertSee('Perlu verifikasi nomor lama');
        $this->assertDatabaseCount('marketing_activities', 0);
    }
}
