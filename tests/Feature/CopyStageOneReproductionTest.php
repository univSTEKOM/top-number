<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CopyStageOneReproductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_leader_channel_can_be_updated_by_superadmin(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $leader = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'toploker']);
        $this->actingAs($admin)->patch(route('superadmin.users.assign-team', $leader), [
            'team_id' => $team->id, 'marketing_channel' => 'topmatch',
        ])->assertSessionHasNoErrors();
        $this->assertSame('topmatch', $leader->fresh()->marketing_channel);
    }

    public function test_superadmin_has_a_reservation_management_page(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get('/superadmin/copy-batches')->assertOk();
    }

    public function test_copy_protocol_has_durable_audit_storage(): void
    {
        $this->assertTrue(Schema::hasTable('copy_batch_events'));
        $this->assertTrue(Schema::hasTable('contact_copy_attempts'));
    }

    public function test_preflight_accepts_arbitrary_valid_account_and_team_names(): void
    {
        $team = Team::create(['name' => fake()->company()]);
        User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'kerja_malam']);
        $this->artisan('contacts:channel-preflight')->assertSuccessful();
    }
}
