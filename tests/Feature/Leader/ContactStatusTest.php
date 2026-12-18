<?php

namespace Tests\Feature\Leader;

use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_status_patch_cannot_bypass_confirmed_copy(): void
    {
        $team = Team::create(['name' => 'Tim Status']);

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

        $contact = Contact::create([
            'phone' => '628111111111',
            'normalized_phone' => '628111111111',
            'period_key' => Contact::activePeriodKey(),
            'team_id' => $team->id,
            'sub_leader_id' => $subLeader->id,
            'input_by' => $subLeader->id,
            'leader_id' => null,
            'status' => Contact::STATUS_UNCONTACTED,
        ]);

        $response = $this->actingAs($leader)
            ->patchJson(route('leader.contacts.status', $contact), [
                'status' => 'contacted',
            ]);

        $response->assertConflict();
        $contact->refresh();
        $this->assertSame(Contact::STATUS_UNCONTACTED, $contact->status);
        $this->assertNull($contact->status_updated_by);
        $this->assertNull($contact->status_updated_at);
    }

    public function test_direct_status_patch_cannot_reopen_contacted_stock(): void
    {
        $team = Team::create(['name' => 'Tim Reset']);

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

        $contact = Contact::create([
            'phone' => '628222222222',
            'normalized_phone' => '628222222222',
            'period_key' => Contact::activePeriodKey(),
            'team_id' => $team->id,
            'sub_leader_id' => $subLeader->id,
            'input_by' => $subLeader->id,
            'status' => Contact::STATUS_CONTACTED,
            'status_updated_by' => $leader->id,
            'status_updated_at' => now(),
        ]);

        $response = $this->actingAs($leader)
            ->patchJson(route('leader.contacts.status', $contact), [
                'status' => 'uncontacted',
            ]);

        $response->assertConflict();

        $contact->refresh();
        $this->assertSame(Contact::STATUS_CONTACTED, $contact->status);
        $this->assertSame($leader->id, $contact->status_updated_by);
        $this->assertNotNull($contact->status_updated_at);
    }
}
