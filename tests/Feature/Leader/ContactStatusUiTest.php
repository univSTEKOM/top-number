<?php

namespace Tests\Feature\Leader;

use App\Models\Contact;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactStatusUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_leader_contacts_page_offers_selected_and_single_copy_instead_of_manual_status(): void
    {
        $team = Team::create(['name' => 'Tim UI Status']);

        $leader = User::factory()->create([
            'role' => User::ROLE_LEADER,
            'team_id' => $team->id,
            'leader_id' => null,
        ]);

        $subLeader = User::factory()->create([
            'role' => User::ROLE_SUB_LEADER,
            'team_id' => $team->id,
            'leader_id' => null,
        ]);

        Contact::create([
            'phone' => '628333333333',
            'normalized_phone' => '628333333333',
            'period_key' => Contact::activePeriodKey(),
            'team_id' => $team->id,
            'sub_leader_id' => $subLeader->id,
            'input_by' => $subLeader->id,
            'leader_id' => null,
            'status' => Contact::STATUS_UNCONTACTED,
        ]);

        $response = $this->actingAs($leader)
            ->get(route('leader.contacts.index'));

        $response->assertOk()
            ->assertSee('copy-selection')
            ->assertSee('copy-one')
            ->assertSee('Copy nomor terpilih')
            ->assertDontSee('contact-status-save');
    }

    public function test_monthly_recap_counts_confirmed_copies_and_legacy_activity_for_the_team(): void
    {
        $team = Team::create(['name' => 'Tim Rekap']);
        $otherTeam = Team::create(['name' => 'Tim Lain']);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER, 'team_id' => $team->id]);

        foreach ([
            ['clipboard_copy', '2026-02-01 00:00:00', true, $team->id],
            ['legacy_status', '2026-01-31 23:59:59', true, $team->id],
            ['clipboard_copy', '2026-01-01 00:00:00', true, $team->id],
            ['legacy_status', '2026-02-02 00:00:00', false, $team->id],
            ['legacy_status', null, true, $team->id],
            ['clipboard_copy', '2026-02-03 00:00:00', true, $otherTeam->id],
        ] as $index => [$source, $occurredAt, $contacted, $teamId]) {
            MarketingActivity::create([
                'activity_key' => 'recap:'.$index,
                'source' => $source,
                'team_id' => $teamId,
                'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
                'phone' => '628333333333',
                'is_contacted' => $contacted,
                'occurred_at' => $occurredAt,
            ]);
        }

        $this->actingAs($leader)->get(route('leader.contacts.index', ['per_page' => 100]))
            ->assertOk()
            ->assertViewHas('monthlyContactedData', fn ($months) => $months->all() === [
                ['label' => '2026-01', 'count' => 1, 'legacy' => 1],
                ['label' => '2026-02', 'count' => 1, 'legacy' => 0],
            ]);
    }
}
