<?php

namespace Tests\Feature\Leader;

use App\Models\Contact;
use App\Models\ContactChannelHistory;
use App\Models\NumberRequest;
use App\Models\NumberRequestLog;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class NumberRequestTest extends TestCase
{
    use RefreshDatabase;

    private function leader(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role' => User::ROLE_LEADER,
            'team_id' => Team::create(['name' => fake()->unique()->company()])->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
    }

    private function contact(User $owner, array $attributes = []): Contact
    {
        $phone = fake()->unique()->numerify('628##########');

        return Contact::create($attributes + [
            'phone' => $phone,
            'normalized_phone' => $phone,
            'period_key' => Contact::activePeriodKey(),
            'team_id' => $owner->team_id,
            'leader_id' => null,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'is_contacted' => false,
            'status' => Contact::STATUS_UNCONTACTED,
        ]);
    }

    private function numberRequest(User $requester, User $source, int $amount = 1): NumberRequest
    {
        return NumberRequest::create([
            'requester_id' => $requester->id,
            'requester_team_id' => $requester->team_id,
            'recipient_team_id' => $source->team_id,
            'amount' => $amount,
            'status' => NumberRequest::STATUS_PENDING,
        ]);
    }

    public function test_team_contacts_block_requests_even_without_legacy_leader_ownership(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $this->contact($requester);

        $this->actingAs($requester)->postJson(route('leader.requests.store'), [
            'recipient_team_id' => $source->team_id, 'amount' => 1,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('number_requests', 0);
    }

    public function test_ineligible_contacts_do_not_block_requests(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $this->contact($requester, ['period_key' => now()->subMonth()->format('Y-m')]);
        $this->contact($requester, ['is_contacted' => true]);
        $this->contact($source, ['leader_id' => $requester->id]);

        $this->actingAs($requester)->postJson(route('leader.requests.store'), [
            'recipient_team_id' => $source->team_id, 'amount' => 1,
            'requester_team_id' => $source->team_id, 'recipient_id' => $source->id,
        ])->assertOk();

        $this->assertDatabaseCount('number_requests', 1);
        $this->assertDatabaseCount('number_request_logs', 1);
        $this->assertDatabaseHas('number_requests', [
            'requester_id' => $requester->id, 'recipient_id' => null,
            'requester_team_id' => $requester->team_id, 'recipient_team_id' => $source->team_id,
        ]);
    }

    public function test_approval_transfers_oldest_eligible_contacts_and_dashboard_matches(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $assistant = User::factory()->create(['role' => User::ROLE_SUB_LEADER, 'team_id' => $source->team_id]);
        $oldest = $this->contact($source, [
            'sub_leader_id' => $assistant->id, 'input_by' => $assistant->id,
            'created_at' => now()->subDays(2),
        ]);
        $newer = $this->contact($source);
        $excluded = [
            $this->contact($source, ['period_key' => now()->subMonth()->format('Y-m'), 'leader_id' => $source->id]),
            $this->contact($source, ['marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH, 'leader_id' => $source->id, 'is_contacted' => true]),
            $this->contact($source, ['is_contacted' => true]),
            $this->contact($requester, ['leader_id' => $source->id]),
        ];
        $numberRequest = $this->numberRequest($requester, $source);

        $this->actingAs($source)->get(route('leader.dashboard.legacy'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['contacts'] - $stats['contacted'] === 2);
        $this->get(route('leader.contacts.index', ['status' => 'uncontacted']))->assertOk()
            ->assertViewHas('contacts', fn ($contacts) => $contacts->total() === 2);

        $this->patchJson(route('leader.requests.approve', $numberRequest), ['response_message' => 'Approved'])->assertOk();

        $this->assertDatabaseHas('contacts', [
            'id' => $oldest->id, 'team_id' => $requester->team_id,
            'leader_id' => $requester->id, 'sub_leader_id' => $assistant->id, 'input_by' => $assistant->id,
        ]);
        foreach ([$newer, ...$excluded] as $contact) {
            $this->assertSame($contact->team_id, $contact->fresh()->team_id);
        }
        $this->assertDatabaseHas('number_requests', ['id' => $numberRequest->id, 'status' => 'approved', 'response_message' => 'Approved']);
        $this->assertDatabaseHas('number_request_logs', ['number_request_id' => $numberRequest->id, 'status' => 'approved']);
        $this->get(route('leader.dashboard.legacy'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['contacts'] - $stats['contacted'] === 1);
        $this->actingAs($requester)->get(route('leader.dashboard.legacy'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['contacts'] - $stats['contacted'] === 2);
        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertForbidden();
    }

    public function test_insufficient_active_team_contacts_leave_request_and_ownership_unchanged(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $contact = $this->contact($source);
        $this->contact($source, ['period_key' => now()->subMonth()->format('Y-m'), 'leader_id' => $source->id]);
        $numberRequest = $this->numberRequest($requester, $source, 2);

        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertUnprocessable();

        $this->assertSame($source->team_id, $contact->fresh()->team_id);
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_transfer_rolls_back_if_approval_log_fails(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $contact = $this->contact($source);
        $numberRequest = $this->numberRequest($requester, $source);
        NumberRequestLog::creating(function (): void {
            throw new RuntimeException('Log failure');
        });

        try {
            $this->withoutExceptionHandling()->actingAs($source)
                ->patchJson(route('leader.requests.approve', $numberRequest));
            $this->fail('Expected log creation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Log failure', $exception->getMessage());
        } finally {
            NumberRequestLog::flushEventListeners();
        }

        $this->assertSame($source->team_id, $contact->fresh()->team_id);
        $this->assertNull($contact->fresh()->leader_id);
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertNull($numberRequest->fresh()->responded_at);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_approval_can_transfer_the_entire_dashboard_availability(): void
    {
        $source = $this->leader();
        $requester = $this->leader();
        $this->contact($source);
        $this->contact($source);
        $numberRequest = $this->numberRequest($requester, $source, 2);

        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertOk();
        $this->get(route('leader.dashboard.legacy'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['contacts'] === 0);
        $this->actingAs($requester)->get(route('leader.contacts.index'))->assertOk()
            ->assertViewHas('contacts', fn ($contacts) => $contacts->total() === 2);

        $anotherRequest = $this->numberRequest($requester, $source);
        $this->actingAs($source)->patchJson(route('leader.requests.approve', $anotherRequest))->assertUnprocessable();
    }

    public function test_leader_without_team_cannot_request_unassigned_contacts(): void
    {
        $requester = $this->leader(['team_id' => null]);
        $source = $this->leader();
        $this->contact($source, ['team_id' => null]);

        $this->actingAs($requester)->postJson(route('leader.requests.store'), [
            'recipient_team_id' => $source->team_id, 'amount' => 1,
        ])->assertForbidden();
        $this->get(route('dashboard'))->assertForbidden();
    }

    public function test_requests_cannot_transfer_to_missing_or_same_teams(): void
    {
        $source = $this->leader();
        $this->contact($source);
        foreach ([['team_id' => null], ['team_id' => $source->team_id]] as $attributes) {
            $requester = $this->leader($attributes);
            $numberRequest = $this->numberRequest($requester, $source);

            $response = $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest));
            if (array_key_exists('marketing_channel', $attributes)) {
                $response->assertUnprocessable();
            } else {
                $response->assertForbidden();
            }
            $this->assertSame('pending', $numberRequest->fresh()->status);
        }
    }

    public function test_requester_and_leaders_outside_the_source_team_cannot_approve(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $contact = $this->contact($source);
        $numberRequest = $this->numberRequest($requester, $source);

        foreach ([$requester, $this->leader(), $this->leader(['team_id' => $requester->team_id]), $this->leader(['team_id' => null])] as $actor) {
            $this->actingAs($actor)->patchJson(route('leader.requests.approve', $numberRequest), [
                'recipient_id' => $actor->id, 'recipient_team_id' => $actor->team_id,
            ])->assertForbidden();
        }

        $this->assertSame($source->team_id, $contact->fresh()->team_id);
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_changing_either_leaders_team_invalidates_the_pending_request(): void
    {
        foreach (['source', 'requester'] as $changedParticipant) {
            $requester = $this->leader();
            $source = $this->leader();
            $contact = $this->contact($source);
            $numberRequest = $this->numberRequest($requester, $source);
            $newTeam = Team::create(['name' => 'New '.$changedParticipant]);
            $participant = $changedParticipant === 'source' ? $source : $requester;
            $participant->update(['team_id' => $newTeam->id]);
            $newContact = $this->contact($source);

            $response = $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest));
            if ($changedParticipant === 'source') {
                $response->assertForbidden();
            } else {
                $response->assertUnprocessable();
            }

            $this->assertSame($contact->team_id, $contact->fresh()->team_id);
            $this->assertSame($newContact->team_id, $newContact->fresh()->team_id);
            $this->assertSame('pending', $numberRequest->fresh()->status);
            $this->assertNull($numberRequest->fresh()->responded_at);
        }
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_legacy_requests_without_team_snapshots_cannot_be_approved(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $contact = $this->contact($source);
        $numberRequest = $this->numberRequest($requester, $source);
        $numberRequest->update(['requester_team_id' => null, 'recipient_team_id' => null]);

        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertForbidden();

        $this->assertSame($source->team_id, $contact->fresh()->team_id);
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_other_team_contacts_cannot_satisfy_approval_despite_matching_legacy_leader_id(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $otherTeam = $this->leader();
        $foreignContact = $this->contact($otherTeam, ['leader_id' => $source->id]);
        $numberRequest = $this->numberRequest($requester, $source);

        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest), [
            'recipient_team_id' => $otherTeam->team_id, 'contact_ids' => [$foreignContact->id],
        ])->assertUnprocessable();

        $this->assertSame($otherTeam->team_id, $foreignContact->fresh()->team_id);
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_approval_ignores_forged_ownership_fields_and_logs_authorized_teams(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $otherTeam = $this->leader();
        $contact = $this->contact($source);
        $foreignContact = $this->contact($otherTeam, ['leader_id' => $source->id, 'created_at' => now()->subDay()]);
        $numberRequest = $this->numberRequest($requester, $source);

        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest), [
            'requester_id' => $otherTeam->id, 'requester_team_id' => $otherTeam->team_id,
            'recipient_team_id' => $otherTeam->team_id, 'contact_ids' => [$foreignContact->id],
        ])->assertOk();

        $this->assertSame($requester->team_id, $contact->fresh()->team_id);
        $this->assertSame($otherTeam->team_id, $foreignContact->fresh()->team_id);
        $this->assertDatabaseHas('number_request_logs', [
            'number_request_id' => $numberRequest->id, 'actor_id' => $source->id, 'status' => 'approved',
            'note' => "Permintaan {$requester->name} dari tim {$requester->team->name} kepada tim {$source->team->name} disetujui oleh {$source->name}. 1 nomor dipindahkan.",
        ]);
    }

    public function test_resolved_requests_cannot_be_approved_or_rejected_again(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $contact = $this->contact($source);
        foreach (['approved', 'rejected'] as $status) {
            $numberRequest = $this->numberRequest($requester, $source);
            $numberRequest->update(['status' => $status]);
            foreach (['approve', 'reject'] as $action) {
                $this->actingAs($source)->patchJson(route('leader.requests.'.$action, $numberRequest))->assertForbidden();
            }
            $this->assertSame($status, $numberRequest->fresh()->status);
        }
        $this->assertSame($source->team_id, $contact->fresh()->team_id);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_changed_roles_or_invalid_channels_prevent_approval(): void
    {
        foreach (['source', 'requester'] as $changedParticipant) {
            foreach ([['role' => User::ROLE_SUB_LEADER], ['marketing_channel' => 'unsupported']] as $changes) {
                $requester = $this->leader();
                $source = $this->leader();
                $contact = $this->contact($source);
                $numberRequest = $this->numberRequest($requester, $source);
                $participant = $changedParticipant === 'source' ? $source : $requester;
                $participant->update($changes);

                $response = $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest));
                if ($changedParticipant === 'source') {
                    $response->assertForbidden();
                } else {
                    $response->assertUnprocessable();
                }
                $this->assertSame($source->team_id, $contact->fresh()->team_id);
                $this->assertSame('pending', $numberRequest->fresh()->status);
            }
        }
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_any_toploker_leader_in_the_requested_team_can_view_and_approve(): void
    {
        $requester = $this->leader(['name' => 'Dina JJ']);
        $requester->team->update(['name' => 'JJ']);
        $source = $this->leader(['name' => 'Arif JB']);
        $source->team->update(['name' => 'JB']);
        $approver = $this->leader(['name' => 'Bima JB', 'team_id' => $source->team_id]);
        $contact = $this->contact($source);

        $this->actingAs($requester)->postJson(route('leader.requests.store'), [
            'recipient_team_id' => $source->team_id, 'amount' => 1, 'message' => 'Mohon nomor tambahan',
        ])->assertOk();
        $numberRequest = NumberRequest::firstOrFail();
        $this->assertNull($numberRequest->recipient_id);

        foreach ([$source, $approver] as $viewer) {
            $this->actingAs($viewer)->get(route('leader.requests.index'))->assertOk()
                ->assertViewHas('pendingCount', 1)
                ->assertSee('Dina JJ')->assertSee('JJ')->assertSee('JB')
                ->assertSee('Mohon nomor tambahan')
                ->assertSee(route('leader.requests.approve', $numberRequest), false);
        }

        $this->actingAs($approver)->patchJson(route('leader.requests.approve', $numberRequest), [
            'responded_by_id' => $source->id, 'response_message' => 'Silakan digunakan',
        ])->assertOk();
        $this->assertDatabaseHas('number_requests', [
            'id' => $numberRequest->id, 'responded_by_id' => $approver->id, 'status' => 'approved',
        ]);
        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id, 'team_id' => $requester->team_id, 'leader_id' => $requester->id,
        ]);
        $this->assertDatabaseHas('number_request_logs', [
            'number_request_id' => $numberRequest->id, 'actor_id' => $approver->id,
            'note' => 'Permintaan Dina JJ dari tim JJ kepada tim JB disetujui oleh Bima JB. 1 nomor dipindahkan.',
        ]);
        foreach ([$requester, $source, $approver] as $viewer) {
            $this->actingAs($viewer)->get(route('leader.requests.index'))->assertOk()
                ->assertSee('Disetujui oleh Bima JB')
                ->assertSee('Permintaan Dina JJ dari tim JJ kepada tim JB disetujui oleh Bima JB. 1 nomor dipindahkan.')
                ->assertSee('Silakan digunakan')
                ->assertDontSee(route('leader.requests.approve', $numberRequest), false);
        }
        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertForbidden();
        $this->actingAs($source)->patchJson(route('leader.requests.reject', $numberRequest))->assertForbidden();
        $this->assertDatabaseCount('number_request_logs', 2);
    }

    public function test_a_teammate_can_reject_and_is_identified_in_the_history(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $responder = $this->leader(['name' => 'Penolak JB', 'team_id' => $source->team_id]);
        $contact = $this->contact($source);
        $numberRequest = $this->numberRequest($requester, $source);

        $this->actingAs($responder)->patchJson(route('leader.requests.reject', $numberRequest), [
            'response_message' => 'Nomor masih diperlukan tim',
        ])->assertOk();

        $this->assertDatabaseHas('number_requests', [
            'id' => $numberRequest->id, 'status' => 'rejected', 'responded_by_id' => $responder->id,
        ]);
        $this->assertDatabaseHas('number_request_logs', [
            'number_request_id' => $numberRequest->id, 'actor_id' => $responder->id, 'status' => 'rejected',
        ]);
        $this->assertSame($source->team_id, $contact->fresh()->team_id);
        $this->actingAs($requester)->get(route('leader.requests.index'))->assertOk()
            ->assertSee('Ditolak oleh Penolak JB')->assertSee('Nomor masih diperlukan tim');
        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertForbidden();
    }

    public function test_request_lists_are_visible_to_both_teams_but_hidden_from_other_teams(): void
    {
        $requester = $this->leader();
        $requesterPeer = $this->leader(['team_id' => $requester->team_id]);
        $source = $this->leader();
        $sourcePeer = $this->leader(['team_id' => $source->team_id]);
        $outsider = $this->leader();
        $numberRequest = $this->numberRequest($requester, $source);
        $this->numberRequest($outsider, $this->leader());

        foreach ([$requester, $requesterPeer, $source, $sourcePeer] as $viewer) {
            $response = $this->actingAs($viewer)->get(route('leader.requests.index'))->assertOk()
                ->assertViewHas('requests', fn ($requests) => $requests->total() === 1 && $requests->first()->id === $numberRequest->id);
            if ((int) $viewer->team_id === (int) $source->team_id) {
                $response->assertSee(route('leader.requests.approve', $numberRequest), false);
            } else {
                $response->assertDontSee(route('leader.requests.approve', $numberRequest), false);
            }
        }
        $this->actingAs($outsider)->get(route('leader.requests.index'))->assertOk()
            ->assertViewHas('requests', fn ($requests) => ! $requests->getCollection()->contains('id', $numberRequest->id));
        $this->actingAs($this->leader(['team_id' => null]))->get(route('leader.requests.index'))->assertForbidden();
    }

    public function test_team_picker_lists_other_teams_with_leaders_of_any_channel(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $this->leader(['team_id' => $source->team_id]);
        $special = $this->leader(['marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH]);
        $empty = Team::create(['name' => 'Tanpa Leader']);
        $this->actingAs($requester)->get(route('leader.requests.index'))->assertOk()
            ->assertViewHas('teams', fn ($teams) => $teams->count() === 2 && $teams->contains('id', $source->team_id) && $teams->contains('id', $special->team_id))
            ->assertSee('name="recipient_team_id"', false)
            ->assertDontSee('name="recipient_id"', false);

        foreach ([$requester->team_id, $empty->id] as $teamId) {
            $this->postJson(route('leader.requests.store'), ['recipient_team_id' => $teamId, 'amount' => 1])->assertUnprocessable();
        }
        $this->postJson(route('leader.requests.store'), ['recipient_id' => $source->id, 'amount' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient_team_id');
        $this->assertDatabaseCount('number_requests', 0);
    }

    public function test_legacy_team_bound_requests_survive_the_original_recipients_departure(): void
    {
        $requester = $this->leader();
        $originalRecipient = $this->leader();
        $actor = $this->leader(['team_id' => $originalRecipient->team_id]);
        $contact = $this->contact($actor);
        $numberRequest = $this->numberRequest($requester, $originalRecipient);
        $numberRequest->update(['recipient_id' => $originalRecipient->id]);
        $originalRecipient->delete();
        $this->assertNull($numberRequest->fresh()->recipient_id);

        $this->actingAs($actor)->patchJson(route('leader.requests.approve', $numberRequest))->assertOk();
        $this->assertSame($requester->team_id, $contact->fresh()->team_id);
        $this->assertSame($actor->id, $numberRequest->fresh()->responded_by_id);
    }

    public function test_subleaders_in_the_source_team_cannot_respond(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $numberRequest = $this->numberRequest($requester, $source);
        foreach ([['role' => User::ROLE_SUB_LEADER]] as $attributes) {
            $actor = $this->leader($attributes + ['team_id' => $source->team_id]);
            foreach (['approve', 'reject'] as $action) {
                $this->actingAs($actor)->patchJson(route('leader.requests.'.$action, $numberRequest))->assertForbidden();
            }
        }
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_pending_team_count_includes_requests_beyond_the_current_page(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        for ($index = 0; $index < 21; $index++) {
            $this->numberRequest($requester, $source);
        }
        $this->actingAs($source)->get(route('leader.requests.index'))->assertOk()
            ->assertViewHas('pendingCount', 21)
            ->assertViewHas('requests', fn ($requests) => $requests->count() === 20 && $requests->total() === 21);
    }

    public function test_rejection_rolls_back_responder_and_status_if_the_log_fails(): void
    {
        $requester = $this->leader();
        $source = $this->leader();
        $actor = $this->leader(['team_id' => $source->team_id]);
        $numberRequest = $this->numberRequest($requester, $source);
        NumberRequestLog::creating(function (): void {
            throw new RuntimeException('Log failure');
        });
        try {
            $this->withoutExceptionHandling()->actingAs($actor)->patchJson(route('leader.requests.reject', $numberRequest));
            $this->fail('Expected log creation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Log failure', $exception->getMessage());
        } finally {
            NumberRequestLog::flushEventListeners();
        }
        $this->assertSame('pending', $numberRequest->fresh()->status);
        $this->assertNull($numberRequest->fresh()->responded_by_id);
        $this->assertNull($numberRequest->fresh()->responded_at);
        $this->assertDatabaseCount('number_request_logs', 0);
    }

    public function test_team_migration_preserves_existing_requests_and_their_response_history(): void
    {
        $migration = require database_path('migrations/2026_12_15_000001_allow_team_number_requests.php');
        $migration->down();
        $requester = $this->leader();
        $recipient = $this->leader(['name' => 'Penyetuju Lama']);
        $numberRequest = NumberRequest::create([
            'requester_id' => $requester->id,
            'recipient_id' => $recipient->id,
            'requester_team_id' => $requester->team_id,
            'recipient_team_id' => $recipient->team_id,
            'amount' => 1,
            'status' => NumberRequest::STATUS_APPROVED,
            'responded_at' => now(),
        ]);
        $numberRequest->logs()->create([
            'actor_id' => $recipient->id, 'status' => NumberRequest::STATUS_APPROVED, 'note' => 'Persetujuan lama.',
        ]);

        $migration->up();

        $this->assertDatabaseHas('number_request_logs', [
            'number_request_id' => $numberRequest->id, 'actor_id' => $recipient->id, 'note' => 'Persetujuan lama.',
        ]);
        $this->assertDatabaseHas('number_requests', [
            'id' => $numberRequest->id, 'recipient_id' => $recipient->id,
            'recipient_team_id' => $recipient->team_id, 'status' => 'approved',
        ]);
        $this->actingAs($requester)->get(route('leader.requests.index'))->assertOk()
            ->assertSee('Disetujui oleh Penyetuju Lama')->assertSee('Persetujuan lama.');
    }

    public function test_original_input_author_remains_visible_after_repeated_transfers_and_archival(): void
    {
        $source = $this->leader();
        $requester = $this->leader();
        $nextRequester = $this->leader();
        $author = User::factory()->create([
            'name' => 'Penginput Asli', 'role' => User::ROLE_SUB_LEADER, 'team_id' => $source->team_id,
        ]);
        $assignedAssistant = User::factory()->create([
            'name' => 'Asisten Penugasan', 'role' => User::ROLE_SUB_LEADER, 'team_id' => $source->team_id,
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $contacts = [
            $this->contact($source, ['input_by' => $author->id, 'sub_leader_id' => $assignedAssistant->id]),
            $this->contact($source, ['input_by' => null, 'sub_leader_id' => $author->id]),
        ];

        $numberRequest = $this->numberRequest($requester, $source, 2);
        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertOk();

        foreach ($contacts as $contact) {
            $this->assertDatabaseHas('contacts', [
                'id' => $contact->id, 'team_id' => $requester->team_id,
                'input_by' => $author->id, 'sub_leader_id' => $contact->sub_leader_id,
            ]);
        }
        $this->actingAs($requester)->get(route('leader.contacts.index'))->assertOk()->assertSee('Penginput Asli');
        $csv = $this->get(route('leader.contacts.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Penginput Asli', $csv);
        $this->assertStringNotContainsString('Asisten Penugasan', $csv);
        $this->actingAs($admin)->get(route('superadmin.contacts.index'))->assertOk()->assertSee('Penginput Asli');

        $nextRequest = $this->numberRequest($nextRequester, $requester, 2);
        $this->actingAs($requester)->patchJson(route('leader.requests.approve', $nextRequest))->assertOk();
        foreach ($contacts as $contact) {
            $this->assertDatabaseHas('contacts', [
                'id' => $contact->id, 'team_id' => $nextRequester->team_id, 'input_by' => $author->id,
            ]);
        }
        $this->actingAs($nextRequester)->get(route('leader.contacts.index'))->assertOk()->assertSee('Penginput Asli');

        $this->artisan('contacts:archive-monthly', ['--period' => Contact::activePeriodKey()])->assertSuccessful();
        foreach ($contacts as $contact) {
            $this->assertDatabaseHas('contact_histories', [
                'contact_id' => $contact->id, 'team_id' => $nextRequester->team_id, 'input_by' => $author->id,
            ]);
        }
        $this->get(route('leader.history.index'))->assertOk()->assertSee('Penginput Asli');
        $this->actingAs($admin)->get(route('superadmin.history.index'))->assertOk()->assertSee('Penginput Asli');
    }

    public function test_all_channels_transfer_shared_team_stock_but_skip_reserved_and_legacy_contacted_numbers(): void
    {
        $requester = $this->leader(['marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH]);
        $source = $this->leader(['marketing_channel' => User::MARKETING_CHANNEL_KERJA_MALAM]);
        $assistant = User::factory()->create(['role' => 'sub_leader', 'team_id' => $source->team_id]);
        $eligible = $this->contact($source, ['marketing_channel' => 'topmatch', 'sub_leader_id' => $assistant->id, 'input_by' => $assistant->id]);
        $legacy = $this->contact($source);
        ContactChannelHistory::setContactedForChannel($legacy, $source, true, 'kerja_malam');
        $pending = $this->contact($source);
        $this->actingAs($source)->postJson(route('leader.contacts.copy.prepare'), [
            'request_id' => (string) Str::uuid(), 'contact_ids' => [$pending->id],
        ])->assertOk();
        $this->actingAs($requester)->postJson(route('leader.requests.store'), ['recipient_team_id' => $source->team_id, 'amount' => 1])->assertOk();
        $numberRequest = NumberRequest::firstOrFail();
        $this->actingAs($source)->patchJson(route('leader.requests.approve', $numberRequest))->assertOk();
        $this->assertSame($requester->team_id, $eligible->fresh()->team_id);
        $this->assertSame($assistant->id, $eligible->fresh()->sub_leader_id);
        $this->assertSame($source->team_id, $legacy->fresh()->team_id);
        $this->assertSame($source->team_id, $pending->fresh()->team_id);
        $this->actingAs($requester)->get(route('leader.contacts.index'))->assertOk()
            ->assertViewHas('contacts', fn ($rows) => $rows->count() === 1 && $rows->first()->id === $eligible->id);
    }
}
