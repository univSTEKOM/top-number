<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactCopyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChannelAccountStageOneTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_and_edit_accept_each_enum_channel_and_arbitrary_team_and_name(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $team = Team::create(['name' => fake()->company()]);
        $this->actingAs($admin);
        foreach (User::allMarketingChannels() as $channel) {
            $email = fake()->unique()->safeEmail();
            $this->post(route('superadmin.leaders.store'), ['name' => fake()->name(), 'email' => $email,
                'password' => 'testing-password', 'team_id' => $team->id, 'marketing_channel' => $channel])->assertSessionHasNoErrors();
            $leader = User::where('email', $email)->firstOrFail();
            foreach (User::allMarketingChannels() as $next) {
                $this->patch(route('superadmin.users.assign-team', $leader), ['team_id' => $team->id, 'marketing_channel' => $next])->assertSessionHasNoErrors();
                $this->assertSame($next, $leader->fresh()->marketing_channel);
            }
        }
        $this->get(route('superadmin.users.index'))->assertOk()->assertSee('marketing_channel')->assertSee('Kerja Malam');
    }

    public function test_backend_rejects_invalid_assignments_and_non_admin_edits(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $leader = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'toploker']);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($leader)->patchJson(route('superadmin.users.assign-team', $leader), ['team_id' => $team->id, 'marketing_channel' => 'topmatch'])->assertForbidden();
        $this->actingAs($admin);
        foreach ([['team_id' => $team->id, 'marketing_channel' => 'unknown'], ['team_id' => 999999, 'marketing_channel' => 'topmatch'], ['team_id' => null, 'marketing_channel' => 'kerja_malam']] as $assignment) {
            $this->patchJson(route('superadmin.users.assign-team', $leader), $assignment)->assertUnprocessable();
            $this->postJson(route('superadmin.leaders.store'), $assignment + ['name' => fake()->name(), 'email' => fake()->safeEmail(), 'password' => 'testing-password'])->assertUnprocessable();
        }
        $this->assertSame('toploker', $leader->fresh()->marketing_channel);
    }

    public function test_prepared_and_review_batches_block_team_channel_changes_and_deletion(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $otherTeam = Team::create(['name' => fake()->company()]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        foreach (['prepared', 'review'] as $status) {
            $leader = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'toploker']);
            ContactCopyBatch::create(['id' => (string) Str::uuid(), 'user_id' => $leader->id, 'actor_id' => $leader->id,
                'actor_name' => $leader->name, 'team_id' => $team->id, 'marketing_channel' => 'toploker', 'status' => $status]);
            $this->actingAs($admin)->patchJson(route('superadmin.users.assign-team', $leader), ['team_id' => $otherTeam->id, 'marketing_channel' => 'topmatch'])->assertUnprocessable();
            $this->deleteJson(route('superadmin.users.destroy', $leader))->assertUnprocessable();
            $this->assertSame($team->id, $leader->fresh()->team_id);
            $this->assertSame('toploker', $leader->fresh()->marketing_channel);
        }
    }

    public function test_account_reassignment_preserves_activity_contact_source_and_switches_future_target_and_attribution(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $newTeam = Team::create(['name' => fake()->company()]);
        $leader = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'toploker']);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $copy = app(ContactCopyService::class);
        $phone = fake()->unique()->numerify('628##########');
        $contact = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $team->id, 'marketing_channel' => 'kerja_malam', 'period_key' => Contact::activePeriodKey()]);
        $batch = $copy->prepare($leader, (string) Str::uuid(), [$contact->id]);
        $attempt = (string) Str::uuid();
        $copy->startAttempt($leader, $batch->id, $attempt);
        $copy->complete($leader, $batch->id, now()->toIso8601String(), $attempt);
        $before = MarketingActivity::firstOrFail()->getAttributes();
        $this->actingAs($admin)->patch(route('superadmin.users.assign-team', $leader), ['team_id' => $newTeam->id, 'marketing_channel' => 'topmatch'])->assertSessionHasNoErrors();
        $this->assertEquals($before, MarketingActivity::firstOrFail()->getAttributes());
        $this->assertSame('kerja_malam', $contact->fresh()->marketing_channel);
        $this->assertSame($team->id, $contact->fresh()->team_id);
        $leader->refresh();
        $this->actingAs($leader)->get(route('leader.dashboard.legacy'))->assertOk()->assertViewHas('mainTargetData', fn ($data) => $data['target'] === 200 && $data['contacted'] === 0);
        $phone = fake()->unique()->numerify('628##########');
        $next = Contact::create(['phone' => $phone, 'normalized_phone' => $phone, 'team_id' => $newTeam->id, 'period_key' => Contact::activePeriodKey()]);
        $batch = $copy->prepare($leader, (string) Str::uuid(), [$next->id]);
        $attempt = (string) Str::uuid();
        $copy->startAttempt($leader, $batch->id, $attempt);
        $copy->complete($leader, $batch->id, now()->toIso8601String(), $attempt);
        $this->assertDatabaseHas('marketing_activities', ['original_contact_id' => $next->id, 'actor_id' => $leader->id, 'team_id' => $newTeam->id, 'marketing_channel' => 'topmatch']);
        $this->assertEquals($before, MarketingActivity::orderBy('id')->first()->getAttributes());
    }
}
