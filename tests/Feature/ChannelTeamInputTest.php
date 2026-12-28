<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChannelTeamInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_topmatch_manual_and_import_distribute_to_assigned_teams_instead_of_global_stock(): void
    {
        $a = Team::create(['name' => 'Input A']);
        $b = Team::create(['name' => 'Input B']);
        $assistant = User::factory()->create(['role' => 'sub_leader', 'marketing_channel' => 'topmatch', 'team_id' => $a->id]);
        $assistant->teams()->attach([$a->id, $b->id]);
        $this->actingAs($assistant)->post(route('subleader.contacts.store'), [
            'entries' => "PT A, 081234567890\nPT B, 081234567891",
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('contacts', ['normalized_phone' => '6281234567890', 'team_id' => $a->id, 'marketing_channel' => 'topmatch']);
        $this->assertDatabaseHas('contacts', ['normalized_phone' => '6281234567891', 'team_id' => $b->id, 'marketing_channel' => 'topmatch']);
        $this->post(route('subleader.contacts.import'), [
            'file' => UploadedFile::fake()->createWithContent('team.csv', "name,phone,city\nPT C,081234567892,Solo\nPT D,081234567893,Bekasi"),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, Contact::where('team_id', $a->id)->count());
        $this->assertSame(2, Contact::where('team_id', $b->id)->count());
        $this->assertSame(0, Contact::whereNull('team_id')->count());
    }

    public function test_topmatch_without_explicit_team_assignment_cannot_create_unassigned_stock(): void
    {
        $assistant = User::factory()->create(['role' => 'sub_leader', 'marketing_channel' => 'topmatch', 'team_id' => null]);
        $this->actingAs($assistant)->post(route('subleader.contacts.store'), ['company_name' => 'PT Company', 'phone' => '081234567890'])
            ->assertForbidden();
        $this->post(route('subleader.contacts.import'), ['file' => UploadedFile::fake()->createWithContent('team.csv', "name,phone\nPT C,081234567892")])
            ->assertForbidden();
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_every_leader_channel_requires_one_team_and_can_be_explicitly_reassigned_without_moving_stock(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $a = Team::create(['name' => 'A']);
        $b = Team::create(['name' => 'B']);
        foreach (User::allMarketingChannels() as $channel) {
            $fields = ['name' => 'Leader '.$channel, 'email' => $channel.'@example.test', 'password' => 'password123', 'marketing_channel' => $channel];
            $this->actingAs($admin)->post(route('superadmin.leaders.store'), $fields)->assertSessionHasErrors('team_id');
            $this->post(route('superadmin.leaders.store'), $fields + ['team_id' => $a->id])->assertSessionHasNoErrors();
            $leader = User::where('email', $fields['email'])->firstOrFail();
            $this->assertSame($channel, $leader->marketing_channel);
            $this->patch(route('superadmin.users.assign-team', $leader), ['team_id' => $b->id])->assertSessionHasNoErrors();
            $this->assertSame($b->id, $leader->fresh()->team_id);
        }
    }

    public function test_pending_copy_blocks_team_reassignment_and_account_deletion(): void
    {
        $team = Team::create(['name' => 'Before']);
        $other = Team::create(['name' => 'After']);
        $leader = User::factory()->create(['role' => 'leader', 'team_id' => $team->id]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $contact = Contact::create(['phone' => '628123456789', 'normalized_phone' => '628123456789', 'team_id' => $team->id, 'period_key' => Contact::activePeriodKey()]);
        $this->actingAs($leader)->postJson(route('leader.contacts.copy.prepare'), ['request_id' => (string) Str::uuid(), 'contact_ids' => [$contact->id]])->assertOk();
        $this->actingAs($admin)->patchJson(route('superadmin.users.assign-team', $leader), ['team_id' => $other->id])->assertUnprocessable();
        $this->deleteJson(route('superadmin.users.destroy', $leader))->assertUnprocessable();
        $this->assertSame($team->id, $leader->fresh()->team_id);
        $this->assertDatabaseHas('users', ['id' => $leader->id]);
    }

    public function test_secondary_team_assistant_is_visible_in_every_channel_and_counts_only_that_teams_input(): void
    {
        $a = Team::create(['name' => 'Primary']);
        $b = Team::create(['name' => 'Secondary']);
        $assistant = User::factory()->create(['role' => 'sub_leader', 'team_id' => $a->id]);
        $assistant->teams()->attach([$a->id, $b->id]);
        $leader = User::factory()->create(['role' => 'leader', 'team_id' => $b->id, 'marketing_channel' => 'kerja_malam']);
        foreach ([$a, $b] as $index => $team) {
            Contact::create(['phone' => '62812345678'.$index, 'normalized_phone' => '62812345678'.$index, 'team_id' => $team->id, 'sub_leader_id' => $assistant->id, 'input_by' => $assistant->id, 'period_key' => Contact::activePeriodKey()]);
        }
        $this->actingAs($leader)->get(route('leader.contacts.index'))->assertOk()
            ->assertViewHas('subLeaders', fn ($rows) => $rows->firstWhere('id', $assistant->id)->contacts_entered_count === 1);
        $this->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('stats', fn ($s) => $s['contacts'] === 1 && $s['sub_leaders'] === 1);
    }
}
