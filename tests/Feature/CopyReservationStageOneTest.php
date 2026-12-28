<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\CopyBatchEvent;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CopyReservationStageOneTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $channel = 'toploker'): array
    {
        $team = Team::create(['name' => fake()->company()]);
        $user = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => $channel]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $phone = fake()->unique()->numerify('628##########');
        $contact = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $team->id, 'period_key' => Contact::activePeriodKey()]);
        $batch = (string) Str::uuid();
        $this->actingAs($user)->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $batch, 'contact_ids' => [$contact->id]])->assertOk();

        return [$user, $admin, $contact, $batch];
    }

    private function start(User $user, string $batch, bool $recovery = false): string
    {
        $attempt = (string) Str::uuid();
        $this->actingAs($user)->postJson(route('leader.contacts.copy.start', $batch), ['attempt_id' => $attempt, 'recovery' => $recovery])
            ->assertOk()->assertJsonPath('can_write', true);

        return $attempt;
    }

    private function resolve(User $admin, string $batch, string $action, array $fields = [])
    {
        return $this->actingAs($admin)->postJson(route('superadmin.copy-batches.resolve', $batch), $fields + [
            'action' => $action, 'reason' => 'Sudah meninjau bukti dan menghubungi pelaku.', 'acknowledged' => true,
        ]);
    }

    public function test_uncertain_attempt_cannot_be_released_by_retry_failure_or_direct_cancel_in_any_channel(): void
    {
        foreach (User::allMarketingChannels() as $channel) {
            [$user, $admin, $contact, $batch] = $this->fixture($channel);
            $first = $this->start($user, $batch);
            $retry = $this->start($user, $batch, true);
            $this->assertDatabaseHas('contact_copy_attempts', ['id' => $first, 'status' => 'unknown']);
            $this->postJson(route('leader.contacts.copy.failed', $batch), ['attempt_id' => $retry, 'reason' => 'Permission denied'])
                ->assertOk()->assertJsonPath('status', 'prepared')->assertJsonPath('clipboard_uncertain', true);
            $this->postJson(route('leader.contacts.copy.cancel', $batch))->assertConflict();
            $this->resolve($admin, $batch, 'cancel')->assertConflict();
            $this->assertSame($batch, $contact->fresh()->pending_copy_batch_id);
            $this->assertDatabaseHas('team_contact_claims', ['batch_id' => $batch, 'completed_at' => null]);
            $this->assertDatabaseHas('copy_batch_events', ['batch_id' => $batch, 'event' => 'uncertain_reservation_held']);
        }
        $this->assertDatabaseCount('marketing_activities', 0);
    }

    public function test_first_definite_failure_can_release_but_repeated_request_is_idempotent_and_audited(): void
    {
        [$user, , $contact, $batch] = $this->fixture();
        $attempt = $this->start($user, $batch);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(route('leader.contacts.copy.failed', $batch), ['attempt_id' => $attempt, 'reason' => 'Clipboard denied'])
                ->assertOk()->assertJsonPath('status', 'cancelled');
        }
        $this->assertNull($contact->fresh()->pending_copy_batch_id);
        $this->assertFalse($contact->fresh()->is_contacted);
        $this->assertDatabaseCount('team_contact_claims', 0);
        $this->assertSame(1, CopyBatchEvent::where('event', 'cancelled')->count());
        $this->assertDatabaseCount('marketing_activities', 0);
    }

    public function test_backend_blocks_new_uuid_or_changed_ids_while_a_batch_is_unresolved(): void
    {
        [$user, , $contact, $batch] = $this->fixture();
        $phone = fake()->unique()->numerify('628##########');
        $other = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $user->team_id, 'period_key' => Contact::activePeriodKey()]);
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => (string) Str::uuid(), 'contact_ids' => [$other->id]])->assertConflict();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $batch, 'contact_ids' => [$other->id]])->assertConflict();
        $this->assertDatabaseCount('contact_copy_batches', 1);
        $this->assertNull($other->fresh()->pending_copy_batch_id);
    }

    public function test_replaying_start_never_authorizes_a_second_os_write_for_the_same_attempt(): void
    {
        [$user, , , $batch] = $this->fixture();
        $attempt = $this->start($user, $batch);
        $this->postJson(route('leader.contacts.copy.start', $batch), ['attempt_id' => $attempt])->assertOk()->assertJsonPath('can_write', false);
        $this->postJson(route('leader.contacts.copy.failed', $batch), ['attempt_id' => $attempt, 'reason' => 'Retry failed'])->assertOk()->assertJsonPath('clipboard_uncertain', true);
        $this->postJson(route('leader.contacts.copy.cancel', $batch))->assertConflict();
        $this->assertDatabaseCount('contact_copy_attempts', 1);
    }

    public function test_complete_requires_a_bound_attempt_and_rejects_manipulated_time(): void
    {
        [$user, , $contact, $batch] = $this->fixture();
        $this->postJson(route('leader.contacts.copy.complete', $batch), ['copied_at' => now()->toIso8601String()])->assertUnprocessable();
        $this->postJson(route('leader.contacts.copy.complete', $batch), ['attempt_id' => (string) Str::uuid(), 'copied_at' => now()->toIso8601String()])->assertConflict();
        $attempt = $this->start($user, $batch);
        foreach ([now()->subHour(), now()->addHour()] as $time) {
            $this->postJson(route('leader.contacts.copy.complete', $batch), ['attempt_id' => $attempt, 'copied_at' => $time->toIso8601String()])->assertUnprocessable();
        }
        $this->assertFalse($contact->fresh()->is_contacted);
        $this->assertDatabaseCount('marketing_activities', 0);
        $this->assertGreaterThanOrEqual(4, CopyBatchEvent::where('event', 'complete_rejected')->count());
    }

    public function test_client_report_after_valid_attempt_is_not_misrepresented_as_os_verified_and_retries_do_not_change_it(): void
    {
        [$user, $admin, $contact, $batch] = $this->fixture('topmatch');
        $attempt = $this->start($user, $batch);
        $time = now()->toIso8601String();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('leader.contacts.copy.complete', $batch), ['attempt_id' => $attempt, 'copied_at' => $time])->assertOk();
        }
        $this->assertDatabaseCount('marketing_activities', 1);
        $event = CopyBatchEvent::where('event', 'copy_confirmed')->firstOrFail();
        $this->assertSame('browser_report', $event->metadata['confirmation']);
        $this->assertSame(1, CopyBatchEvent::where('event', 'copy_confirmed')->count());
        $this->postJson(route('leader.contacts.copy.complete', $batch), ['attempt_id' => $attempt, 'copied_at' => now()->addDay()->toIso8601String()])->assertConflict();
        $this->postJson(route('leader.contacts.copy.cancel', $batch))->assertConflict();
        $this->resolve($admin, $batch, 'cancel')->assertConflict();
        $this->assertTrue($contact->fresh()->is_contacted);
    }

    public function test_other_marketers_and_roles_cannot_operate_another_batch_or_admin_review(): void
    {
        [$user, $admin, , $batch] = $this->fixture();
        $other = User::factory()->create(['role' => 'leader', 'team_id' => $user->team_id, 'marketing_channel' => 'kerja_malam']);
        $this->actingAs($other)->get(route('superadmin.copy-batches.index'))->assertForbidden();
        $this->resolve($other, $batch, 'cancel')->assertForbidden();
        $this->actingAs($other)->postJson(route('leader.contacts.copy.cancel', $batch))->assertNotFound();
        $this->postJson(route('leader.contacts.copy.start', $batch), ['attempt_id' => (string) Str::uuid()])->assertNotFound();
        $this->postJson(route('leader.contacts.copy.complete', $batch), ['attempt_id' => (string) Str::uuid(), 'copied_at' => now()->toIso8601String()])->assertNotFound();
        $this->actingAs($admin)->get(route('superadmin.copy-batches.show', $batch))->assertOk()->assertSee((string) $user->id);
    }

    public function test_admin_hold_resume_and_conservative_resolution_are_logged_without_copy_target_credit(): void
    {
        [$user, $admin, $contact, $batch] = $this->fixture('kerja_malam');
        $attempt = $this->start($user, $batch, true);
        $this->resolve($admin, $batch, 'hold')->assertOk()->assertJsonPath('status', 'review');
        $this->actingAs($user)->postJson(route('leader.contacts.copy.complete', $batch), ['attempt_id' => $attempt, 'copied_at' => now()->toIso8601String()])->assertConflict();
        $this->resolve($admin, $batch, 'resume')->assertOk();
        $this->assertTrue(ContactCopyBatch::find($batch)->clipboard_uncertain);
        $this->resolve($admin, $batch, 'consume')->assertOk()->assertJsonPath('status', 'consumed');
        $this->assertTrue($contact->fresh()->is_contacted);
        $this->assertNull($contact->fresh()->pending_copy_batch_id);
        $this->assertDatabaseHas('team_contact_claims', ['batch_id' => $batch]);
        $this->assertNotNull(DB::table('team_contact_claims')->where('batch_id', $batch)->value('completed_at'));
        $this->assertSame(0, MarketingActivity::where('source', 'clipboard_copy')->count());
        $this->assertDatabaseHas('marketing_activities', ['source' => 'administrative_hold', 'actor_id' => $admin->id, 'batch_id' => $batch]);
        $this->actingAs($user)->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['contacted'] === 0 && $data['target'] === 200);
        foreach (['admin_held', 'admin_resumed', 'admin_consumed'] as $event) {
            $this->assertDatabaseHas('copy_batch_events', ['batch_id' => $batch, 'actor_id' => $admin->id, 'event' => $event]);
        }
        $this->artisan('contacts:archive-monthly', ['--period' => Contact::activePeriodKey()])->assertSuccessful();
        $this->assertSame(0, MarketingActivity::where('source', 'legacy_status')->count());
        $this->assertDatabaseHas('contact_histories', ['contact_id' => $contact->id, 'is_contacted' => true]);
    }

    public function test_admin_safe_cancellation_requires_reason_and_acknowledgement_and_cannot_be_replayed_as_a_new_decision(): void
    {
        [, $admin, $contact, $batch] = $this->fixture();
        $this->resolve($admin, $batch, 'cancel', ['reason' => ''])->assertUnprocessable();
        $this->resolve($admin, $batch, 'cancel', ['acknowledged' => false])->assertUnprocessable();
        $this->resolve($admin, $batch, 'cancel')->assertOk();
        $this->resolve($admin, $batch, 'cancel')->assertConflict();
        $this->assertSame(1, CopyBatchEvent::where('event', 'admin_cancelled')->count());
        $this->assertFalse($contact->fresh()->is_contacted);
        $this->assertDatabaseCount('team_contact_claims', 0);
    }

    public function test_prepare_and_cancel_pattern_is_held_for_review_instead_of_being_released(): void
    {
        [$user, $admin, $contact, $batch] = $this->fixture();
        for ($i = 0; $i < config('contact_copy.cancellations_before_review'); $i++) {
            if ($i) {
                $batch = (string) Str::uuid();
                $this->actingAs($user)->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $batch, 'contact_ids' => [$contact->id]])->assertOk();
            }
            $this->postJson(route('leader.contacts.copy.cancel', $batch))->assertOk();
        }
        $this->assertSame('review', ContactCopyBatch::find($batch)->status);
        $this->assertNotNull($contact->fresh()->pending_copy_batch_id);
        $this->actingAs($admin)->get(route('superadmin.copy-batches.index'))->assertOk()->assertSee('cancel_review_required');
    }

    public function test_rate_limit_is_per_actor_and_throttled_requests_are_audited_without_releasing_stock(): void
    {
        config(['contact_copy.prepare_per_minute' => 2]);
        [$user, , $contact, $batch] = $this->fixture();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $batch, 'contact_ids' => [$contact->id]])->assertOk();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $batch, 'contact_ids' => [$contact->id]])->assertStatus(429);
        $this->assertDatabaseHas('copy_batch_events', ['actor_id' => $user->id, 'event' => 'throttled']);
        $this->assertSame($batch, $contact->fresh()->pending_copy_batch_id);
    }

    public function test_administrative_rate_limit_handles_bound_model_and_records_the_rejection(): void
    {
        config(['contact_copy.admin_per_minute' => 1]);
        [, $admin, , $batch] = $this->fixture();
        $this->resolve($admin, $batch, 'hold')->assertOk();
        $this->resolve($admin, $batch, 'resume')->assertStatus(429);
        $this->assertDatabaseHas('copy_batch_events', ['batch_id' => $batch, 'actor_id' => $admin->id, 'event' => 'throttled']);
        $this->assertSame('review', ContactCopyBatch::findOrFail($batch)->status);
    }

    public function test_terminal_state_can_be_recovered_after_reassignment_without_exposing_phones_or_other_actors_batches(): void
    {
        [$user, $admin, $contact, $batch] = $this->fixture();
        $this->resolve($admin, $batch, 'consume')->assertOk();
        $user->update(['marketing_channel' => 'topmatch', 'team_id' => Team::create(['name' => fake()->company()])->id]);
        $this->actingAs($user->fresh())->getJson(route('leader.contacts.copy.state', $batch))->assertOk()->assertJsonPath('status', 'consumed')->assertDontSee($contact->phone);
        $other = User::factory()->create(['role' => 'leader', 'team_id' => $user->team_id, 'marketing_channel' => 'topmatch']);
        $this->actingAs($other)->getJson(route('leader.contacts.copy.state', $batch))->assertNotFound();
        $this->assertDatabaseCount('marketing_activities', 1);
        $this->assertSame(0, MarketingActivity::where('source', 'clipboard_copy')->count());
    }

    public function test_copy_state_distinguishes_a_missing_batch_from_an_active_reservation(): void
    {
        [, , $contact, $batch] = $this->fixture();

        $this->getJson(route('leader.contacts.copy.state', (string) Str::uuid()))
            ->assertNotFound()->assertJsonPath('code', 'copy_batch_missing');
        $this->getJson(route('leader.contacts.copy.state', $batch))
            ->assertOk()->assertJsonPath('status', 'prepared')->assertDontSee($contact->phone);
        $this->assertSame($batch, $contact->fresh()->pending_copy_batch_id);
    }
}
