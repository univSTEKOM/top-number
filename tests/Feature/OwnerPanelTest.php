<?php

namespace Tests\Feature;

use App\Filament\Owner\Pages\OwnerDashboard;
use App\Filament\Owner\Pages\OwnerReports;
use App\Filament\Owner\Resources\AuditLogs\AuditLogResource;
use App\Filament\Owner\Resources\ContactHistories\ContactHistoryResource;
use App\Filament\Owner\Resources\Contacts\ContactResource;
use App\Filament\Owner\Resources\CopyBatches\ContactCopyBatchResource;
use App\Filament\Owner\Resources\CopyBatchEvents\CopyBatchEventResource;
use App\Filament\Owner\Resources\MarketingActivities\MarketingActivityResource;
use App\Filament\Owner\Resources\NumberRequests\NumberRequestResource;
use App\Filament\Owner\Resources\Teams\Pages\CreateTeam;
use App\Filament\Owner\Resources\Teams\Pages\EditTeam;
use App\Filament\Owner\Resources\Teams\TeamResource;
use App\Filament\Owner\Resources\Users\Pages\CreateUser;
use App\Filament\Owner\Resources\Users\Pages\EditUser;
use App\Filament\Owner\Resources\Users\Pages\ListUsers;
use App\Filament\Owner\Resources\Users\UserResource;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\ContactHistory;
use App\Models\CopyBatchEvent;
use App\Models\MarketingActivity;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactCopyService;
use App\Services\CopyReservationReviewService;
use App\Services\OwnerAnalyticsService;
use Database\Seeders\OwnerSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('owner'));
    }

    private function owner(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
    }

    private function contact(Team $team, array $attributes = []): Contact
    {
        $phone = $attributes['phone'] ?? fake()->unique()->numerify('628##########');

        return Contact::unguarded(fn () => Contact::create($attributes + [
            'team_id' => $team->id,
            'phone' => $phone,
            'normalized_phone' => $attributes['normalized_phone'] ?? $phone,
            'period_key' => Contact::activePeriodKey(),
            'contact_name' => fake()->company(),
            'city' => 'Jakarta',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]));
    }

    public function test_owner_can_access_owner_panel_and_all_resources_while_non_owners_are_denied(): void
    {
        $team = Team::create(['name' => 'Team Alpha']);
        $owner = $this->owner();
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $leader = User::factory()->create([
            'role' => User::ROLE_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $assistant = User::factory()->create([
            'role' => User::ROLE_SUB_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $assistant->teams()->sync([$team->id]);

        $contact = $this->contact($team);
        $history = ContactHistory::create([
            'contact_id' => 99999,
            'contact_name' => 'PT Arsip',
            'phone' => '628199998888',
            'normalized_phone' => '628199998888',
            'period_key' => '2026-01',
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'archive_period' => '2026-01',
            'archived_at' => now()->subMonth(),
            'original_created_at' => now()->subMonths(2),
        ]);
        $activity = MarketingActivity::create([
            'activity_key' => 'copy:'.$contact->id,
            'source' => 'clipboard_copy',
            'original_contact_id' => $contact->id,
            'team_id' => $team->id,
            'user_id' => $leader->id,
            'actor_id' => $leader->id,
            'actor_name' => $leader->name,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'contact_name' => $contact->contact_name,
            'phone' => $contact->phone,
            'normalized_phone' => $contact->normalized_phone,
            'is_contacted' => true,
            'occurred_at' => now(),
        ]);
        $numberRequest = NumberRequest::create([
            'requester_id' => $leader->id,
            'requester_team_id' => $team->id,
            'recipient_team_id' => $team->id,
            'amount' => 5,
            'status' => NumberRequest::STATUS_PENDING,
        ]);
        $batch = ContactCopyBatch::create([
            'id' => (string) Str::uuid(),
            'user_id' => $leader->id,
            'actor_id' => $leader->id,
            'actor_name' => $leader->name,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'status' => 'prepared',
        ]);
        $event = CopyBatchEvent::create([
            'batch_id' => $batch->id,
            'actor_id' => $leader->id,
            'actor_name' => $leader->name,
            'actor_role' => User::ROLE_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'event' => 'prepared',
            'to_status' => 'prepared',
            'occurred_at' => now(),
        ]);
        $audit = AuditLog::create([
            'actor_id' => $owner->id,
            'actor_name' => $owner->name,
            'actor_role' => User::ROLE_OWNER,
            'action' => 'team_created',
            'target_type' => 'Team',
            'target_id' => $team->id,
            'target_label' => $team->name,
            'occurred_at' => now(),
        ]);

        $ownerUrls = [
            '/owner',
            '/owner/profile',
            OwnerReports::getUrl(),
            UserResource::getUrl('index'),
            UserResource::getUrl('create'),
            UserResource::getUrl('view', ['record' => $leader]),
            UserResource::getUrl('edit', ['record' => $leader]),
            TeamResource::getUrl('index'),
            TeamResource::getUrl('create'),
            TeamResource::getUrl('view', ['record' => $team]),
            TeamResource::getUrl('edit', ['record' => $team]),
            ContactResource::getUrl('index'),
            ContactResource::getUrl('view', ['record' => $contact]),
            ContactHistoryResource::getUrl('index'),
            ContactHistoryResource::getUrl('view', ['record' => $history]),
            MarketingActivityResource::getUrl('index'),
            MarketingActivityResource::getUrl('view', ['record' => $activity]),
            NumberRequestResource::getUrl('index'),
            NumberRequestResource::getUrl('view', ['record' => $numberRequest]),
            ContactCopyBatchResource::getUrl('index'),
            ContactCopyBatchResource::getUrl('view', ['record' => $batch]),
            CopyBatchEventResource::getUrl('index'),
            CopyBatchEventResource::getUrl('view', ['record' => $event]),
            AuditLogResource::getUrl('index'),
            AuditLogResource::getUrl('view', ['record' => $audit]),
        ];

        // Unauthenticated users are redirected to the single Breeze login page.
        $this->get('/owner')->assertRedirect(route('login'));
        $this->get('/owner/login')->assertNotFound();

        // Owner has full access to all Owner panel routes.
        $this->actingAs($owner);
        foreach ($ownerUrls as $url) {
            $this->get($url)->assertOk();
        }

        // Superadmin, Marketing Utama, and Asisten Marketing are strictly forbidden.
        foreach ([$superadmin, $leader, $assistant] as $nonOwner) {
            $this->actingAs($nonOwner);
            foreach ($ownerUrls as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->assertFalse(OwnerDashboard::canAccess());
            $this->assertFalse(OwnerReports::canAccess());
        }
    }

    public function test_single_auth_system_redirects_owner_to_owner_panel_and_blocks_inactive_accounts(): void
    {
        $owner = $this->owner(['password' => 'secret-pass-123']);

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'secret-pass-123',
        ])->assertRedirect('/owner');

        $this->assertNotNull($owner->fresh()->last_activity_at);

        $this->get(route('dashboard'))->assertRedirect('/owner');

        $this->post('/logout')->assertRedirect('/');

        $owner->forceFill(['is_active' => false])->save();

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'secret-pass-123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($owner->fresh())->get('/owner')->assertForbidden();
    }

    public function test_owner_sees_cross_team_contacts_masked_while_leaders_stay_scoped_to_own_team(): void
    {
        $teamA = Team::create(['name' => 'Tim Alpha']);
        $teamB = Team::create(['name' => 'Tim Beta']);
        $leaderA = User::factory()->create([
            'role' => User::ROLE_LEADER,
            'team_id' => $teamA->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $leaderB = User::factory()->create([
            'role' => User::ROLE_LEADER,
            'team_id' => $teamB->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
        ]);
        $assistantB = User::factory()->create([
            'role' => User::ROLE_SUB_LEADER,
            'team_id' => $teamB->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
        ]);
        $assistantB->teams()->sync([$teamB->id]);

        $contactA = $this->contact($teamA, [
            'contact_name' => 'PT Alpha Lintas',
            'phone' => '628111110111',
            'normalized_phone' => '628111110111',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $contactB = $this->contact($teamB, [
            'contact_name' => 'PT Beta Lintas',
            'phone' => '628222220222',
            'normalized_phone' => '628222220222',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
            'sub_leader_id' => $assistantB->id,
            'input_by' => $assistantB->id,
        ]);

        $owner = $this->owner();

        $this->actingAs($owner)
            ->get(ContactResource::getUrl('index'))
            ->assertOk()
            ->assertSee('PT Alpha Lintas')
            ->assertSee('PT Beta Lintas')
            ->assertSee('••••0111')
            ->assertSee('••••0222')
            ->assertDontSee('628111110111')
            ->assertDontSee('628222220222');

        $this->actingAs($owner)
            ->get(ContactResource::getUrl('view', ['record' => $contactB]))
            ->assertOk()
            ->assertSee('PT Beta Lintas')
            ->assertSee('••••0222')
            ->assertDontSee('628222220222');

        // Existing team/channel scope remains strictly enforced for Marketing Utama & Asisten.
        $this->actingAs($leaderA)
            ->get(route('leader.contacts.index'))
            ->assertOk()
            ->assertSee('PT Alpha Lintas')
            ->assertDontSee('PT Beta Lintas');

        $this->actingAs($leaderB)
            ->postJson(route('leader.contacts.copy.prepare'), [
                'request_id' => (string) Str::uuid(),
                'contact_ids' => [$contactA->id],
            ])
            ->assertNotFound();
    }

    public function test_policies_enforce_authorization_and_forbid_permanent_deletion_or_bypass(): void
    {
        $team = Team::create(['name' => 'Tim Policy']);
        $owner = $this->owner();
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $leader = User::factory()->create([
            'role' => User::ROLE_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $contact = $this->contact($team);
        $history = ContactHistory::create([
            'contact_id' => 101,
            'phone' => '628112233445',
            'normalized_phone' => '628112233445',
            'team_id' => $team->id,
            'archive_period' => '2026-01',
            'archived_at' => now(),
        ]);
        $activity = MarketingActivity::create([
            'activity_key' => 'copy:policy-1',
            'source' => 'clipboard_copy',
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'phone' => '628112233445',
            'is_contacted' => true,
            'occurred_at' => now(),
        ]);
        $request = NumberRequest::create([
            'requester_id' => $leader->id,
            'requester_team_id' => $team->id,
            'recipient_team_id' => $team->id,
            'amount' => 1,
            'status' => NumberRequest::STATUS_PENDING,
        ]);
        $batch = ContactCopyBatch::create([
            'id' => (string) Str::uuid(),
            'user_id' => $leader->id,
            'actor_id' => $leader->id,
            'actor_name' => $leader->name,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'status' => 'prepared',
        ]);
        $event = CopyBatchEvent::create([
            'batch_id' => $batch->id,
            'event' => 'prepared',
            'occurred_at' => now(),
        ]);
        $audit = AuditLog::create([
            'action' => 'test',
            'occurred_at' => now(),
        ]);

        // Owner cannot permanently delete any records or mutate read-only operational evidence.
        $this->assertTrue(Gate::forUser($owner)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($owner)->allows('create', User::class));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $leader));
        $this->assertFalse(Gate::forUser($owner)->allows('delete', $leader));
        $this->assertFalse(Gate::forUser($owner)->allows('deleteAny', User::class));

        $this->assertTrue(Gate::forUser($owner)->allows('viewAny', Team::class));
        $this->assertTrue(Gate::forUser($owner)->allows('create', Team::class));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $team));
        $this->assertFalse(Gate::forUser($owner)->allows('delete', $team));

        foreach ([$contact, $history, $activity, $request, $batch, $event, $audit] as $readOnlyRecord) {
            $class = $readOnlyRecord::class;
            $this->assertTrue(Gate::forUser($owner)->allows('viewAny', $class));
            $this->assertTrue(Gate::forUser($owner)->allows('view', $readOnlyRecord));
            $this->assertFalse(Gate::forUser($owner)->allows('create', $class));
            $this->assertFalse(Gate::forUser($owner)->allows('update', $readOnlyRecord));
            $this->assertFalse(Gate::forUser($owner)->allows('delete', $readOnlyRecord));
            $this->assertFalse(Gate::forUser($owner)->allows('deleteAny', $class));
        }

        // Superadmin has zero Owner policy permissions.
        $this->assertFalse(Gate::forUser($superadmin)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($superadmin)->allows('viewAny', Team::class));
        $this->assertFalse(Gate::forUser($superadmin)->allows('viewAny', Contact::class));
        $this->assertFalse(Gate::forUser($superadmin)->allows('viewAny', AuditLog::class));

        // Direct HTTP requests to create/edit/delete on read-only resources return 403/404.
        $this->actingAs($owner);
        $this->get('/owner/contacts/create')->assertNotFound();
        $this->get('/owner/copy-batches/'.$batch->id.'/edit')->assertNotFound();
        $this->actingAs($superadmin);
        Livewire::test(ListUsers::class)->assertForbidden();
    }

    public function test_owner_user_and_team_management_logs_audit_respects_copy_locks_and_preserves_snapshots(): void
    {
        $teamA = Team::create(['name' => 'Team Lama']);
        $teamB = Team::create(['name' => 'Team Baru']);
        $owner = $this->owner();
        $leader = User::factory()->create([
            'name' => 'Leader Asli',
            'role' => User::ROLE_LEADER,
            'team_id' => $teamA->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);

        $contact = $this->contact($teamA);
        $copyService = app(ContactCopyService::class);
        $batch = $copyService->prepare($leader, (string) Str::uuid(), [$contact->id]);
        $attempt = (string) Str::uuid();
        $copyService->startAttempt($leader, $batch->id, $attempt);
        $copyService->complete($leader, $batch->id, now()->toIso8601String(), $attempt);
        $activityBefore = MarketingActivity::firstOrFail()->getAttributes();

        $this->actingAs($owner);

        // Create a dynamic team via Livewire CreateTeam; existing contact ownership stays on Team Lama.
        Livewire::test(CreateTeam::class)
            ->fillForm(['name' => 'Team Dinamis Baru'])
            ->call('create')
            ->assertHasNoFormErrors();

        $createdTeam = Team::where('name', 'Team Dinamis Baru')->firstOrFail();
        $this->assertSame($teamA->id, $contact->fresh()->team_id);

        // Rename Team Lama -> Team Lama Updated; contact ownership does not change.
        Livewire::test(EditTeam::class, ['record' => $teamA->getRouteKey()])
            ->fillForm(['name' => 'Team Lama Updated'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Team Lama Updated', $teamA->fresh()->name);
        $this->assertSame($teamA->id, $contact->fresh()->team_id);

        // Create a new assistant dynamically via CreateUser.
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Asisten Dinamis',
                'email' => 'asisten.dinamis@example.com',
                'role' => User::ROLE_SUB_LEADER,
                'is_active' => true,
                'password' => 'password123',
                'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
                'team_ids' => [(string) $teamA->id, (string) $createdTeam->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $createdAssistant = User::where('email', 'asisten.dinamis@example.com')->firstOrFail();
        $this->assertEqualsCanonicalizing([$teamA->id, $createdTeam->id], $createdAssistant->inputTeamIds());

        // Create an unresolved batch for leader; Owner cannot reassign or deactivate leader while held.
        $otherContact = $this->contact($teamA);
        $pendingBatch = $copyService->prepare($leader, (string) Str::uuid(), [$otherContact->id]);

        Livewire::test(EditUser::class, ['record' => $leader->getRouteKey()])
            ->fillForm([
                'name' => 'Leader Asli',
                'email' => $leader->email,
                'role' => User::ROLE_LEADER,
                'is_active' => true,
                'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
                'team_id' => (string) $teamB->id,
            ])
            ->call('save')
            ->assertHasFormErrors(['team_id']);

        $this->assertSame($teamA->id, $leader->fresh()->team_id);
        $this->assertSame(User::MARKETING_CHANNEL_TOPLOKER, $leader->fresh()->marketing_channel);

        // Cancel the pre-attempt pending batch cleanly via existing service, then reassign leader.
        $copyService->cancel($leader, $pendingBatch->id);

        Livewire::test(EditUser::class, ['record' => $leader->getRouteKey()])
            ->fillForm([
                'name' => 'Leader Baru',
                'email' => $leader->email,
                'role' => User::ROLE_LEADER,
                'is_active' => false,
                'marketing_channel' => User::MARKETING_CHANNEL_KERJA_MALAM,
                'team_id' => (string) $teamB->id,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $leader->refresh();
        $this->assertSame('Leader Baru', $leader->name);
        $this->assertFalse($leader->isActive());
        $this->assertSame($teamB->id, $leader->team_id);
        $this->assertSame(User::MARKETING_CHANNEL_KERJA_MALAM, $leader->marketing_channel);

        // Historical snapshot activity is completely untouched by user/team edits.
        $this->assertEquals($activityBefore, MarketingActivity::firstOrFail()->getAttributes());

        // Audit logs recorded every configuration change.
        $this->assertDatabaseHas('audit_logs', ['action' => 'team_created', 'target_label' => 'Team Dinamis Baru']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team_updated', 'target_label' => 'Team Lama Updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_created', 'target_label' => 'Asisten Dinamis']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_updated', 'target_id' => $leader->id]);
    }

    public function test_dashboard_metrics_and_historical_reports_reflect_actual_database_state(): void
    {
        $teamA = Team::create(['name' => 'Team A']);
        $teamB = Team::create(['name' => 'Team B']);
        $owner = $this->owner();
        $leaderTl = User::factory()->create([
            'name' => 'Leader TL',
            'role' => User::ROLE_LEADER,
            'team_id' => $teamA->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $leaderTm = User::factory()->create([
            'name' => 'Leader TM',
            'role' => User::ROLE_LEADER,
            'team_id' => $teamB->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
        ]);
        $leaderKm = User::factory()->create([
            'name' => 'Leader KM',
            'role' => User::ROLE_LEADER,
            'team_id' => $teamB->id,
            'marketing_channel' => User::MARKETING_CHANNEL_KERJA_MALAM,
        ]);

        // Contacts: 1 copied (TL), 1 available, 1 invalid phone, 1 reserved (KM), 1 archived.
        $cCopied = $this->contact($teamA);
        $cAvailable = $this->contact($teamA);
        $cInvalid = $this->contact($teamB, ['phone' => 'invalid', 'normalized_phone' => 'invalid']);
        $cReserved = $this->contact($teamB);

        ContactHistory::create([
            'contact_id' => 777,
            'contact_name' => 'Arsip Lama',
            'phone' => '628555555555',
            'normalized_phone' => '628555555555',
            'period_key' => '2026-01',
            'team_id' => $teamA->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'archive_period' => '2026-01',
            'archived_at' => now()->subMonth(),
            'original_created_at' => now()->subMonths(2),
        ]);

        $copyService = app(ContactCopyService::class);
        $batchTl = $copyService->prepare($leaderTl, (string) Str::uuid(), [$cCopied->id]);
        $attemptTl = (string) Str::uuid();
        $copyService->startAttempt($leaderTl, $batchTl->id, $attemptTl);
        $copyService->complete($leaderTl, $batchTl->id, now()->toIso8601String(), $attemptTl);

        // Historical copy 10 days ago for Topmatch before reassigning account.
        MarketingActivity::create([
            'activity_key' => 'copy:hist-tm-1',
            'source' => 'clipboard_copy',
            'team_id' => $teamB->id,
            'user_id' => $leaderTm->id,
            'actor_id' => $leaderTm->id,
            'actor_name' => 'Leader TM Historis',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
            'phone' => '628777777771',
            'normalized_phone' => '628777777771',
            'is_contacted' => true,
            'occurred_at' => now()->subDays(10),
        ]);

        // Pre-clipboard legacy contacted record 45 days ago (kept separate from confirmed copies).
        MarketingActivity::create([
            'activity_key' => 'legacy:contact:8881',
            'source' => 'legacy_status',
            'original_contact_id' => 8881,
            'team_id' => $teamA->id,
            'user_id' => $leaderTl->id,
            'actor_id' => $leaderTl->id,
            'actor_name' => 'Leader TL',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'phone' => '628666666661',
            'normalized_phone' => '628666666661',
            'is_contacted' => true,
            'occurred_at' => now()->subDays(45),
        ]);

        // Reassign Leader TM to Team A / Kerja Malam; historical report for 10 days ago must keep Topmatch + Team B!
        $leaderTm->update([
            'name' => 'Leader TM Baru',
            'team_id' => $teamA->id,
            'marketing_channel' => User::MARKETING_CHANNEL_KERJA_MALAM,
        ]);

        // Pending reservation with review flag on Team B.
        $pendingBatch = $copyService->prepare($leaderKm, (string) Str::uuid(), [$cReserved->id]);
        $pendingBatch->update(['needs_review' => true, 'clipboard_uncertain' => true]);

        // Pending stock request.
        NumberRequest::create([
            'requester_id' => $leaderTl->id,
            'requester_team_id' => $teamA->id,
            'recipient_team_id' => $teamB->id,
            'amount' => 1,
            'status' => NumberRequest::STATUS_PENDING,
        ]);

        $analytics = app(OwnerAnalyticsService::class);
        $metrics = $analytics->getDashboardMetrics();

        $this->assertSame(5, $metrics['total_contacts']);
        $this->assertSame(4, $metrics['active_contacts']);
        $this->assertSame(1, $metrics['archived_contacts']);
        $this->assertSame(1, $metrics['available_stock']);
        $this->assertSame(3, $metrics['uncontacted_contacts']);
        $this->assertSame(1, $metrics['invalid_or_review_contacts']);
        $this->assertSame(2, $metrics['copied_total']);
        $this->assertSame(1, $metrics['copied_today']);
        $this->assertSame(1, $metrics['pending_requests_count']);
        $this->assertSame(1, $metrics['unresolved_batches_count']);
        $this->assertSame(1, $metrics['review_batches_count']);

        $this->actingAs($owner)
            ->get('/owner')
            ->assertOk()
            ->assertSee('Team A')
            ->assertSee('Team B')
            ->assertSee('Toploker')
            ->assertSee('Topmatch')
            ->assertSee('Kerja Malam');

        // Historical report on exact date 10 days ago preserves snapshot identity, team, channel & target (200).
        $historicalDay = now()->subDays(10)->toDateString();
        $historicalReport = $analytics->getLeaderPerformance(
            now()->subDays(10)->startOfDay(),
            now()->subDays(10)->endOfDay(),
            $teamB->id,
            User::MARKETING_CHANNEL_TOPMATCH
        );

        $row = $historicalReport->firstWhere('actor_id', $leaderTm->id);
        $this->assertNotNull($row);
        $this->assertSame('Leader TM Historis (#'.$leaderTm->id.')', $row['actor_name']);
        $this->assertSame('Team B', $row['team_name']);
        $this->assertSame('Topmatch', $row['channel_label']);
        $this->assertSame(200, $row['daily_target']);
        $this->assertSame(1, $row['copied']);
        $this->assertSame(0.5, $row['achievement_pct']);

        // OwnerReports Livewire page renders and exports CSV safely.
        $this->actingAs($owner);
        Livewire::test(OwnerReports::class)
            ->set('startDate', $historicalDay)
            ->set('endDate', $historicalDay)
            ->assertSee('Leader TM Historis')
            ->set('teamId', (string) $teamB->id)
            ->set('channel', User::MARKETING_CHANNEL_TOPMATCH)
            ->set('leaderId', (string) $leaderTm->id)
            ->assertSee('Leader TM Historis')
            ->call('applyDatePreset', '30d')
            ->call('exportCsv')
            ->assertFileDownloaded();

        // Legacy-only historical range shows legacy_status separately while keeping confirmed copy at 0.
        $legacyDay = now()->subDays(45)->toDateString();
        $legacyReport = $analytics->getLeaderPerformance(
            now()->subDays(45)->startOfDay(),
            now()->subDays(45)->endOfDay(),
            $teamA->id,
            User::MARKETING_CHANNEL_TOPLOKER
        );
        $legacyLeaderRow = $legacyReport->firstWhere('actor_id', $leaderTl->id);
        $this->assertNotNull($legacyLeaderRow);
        $this->assertSame(0, $legacyLeaderRow['copied']);
        $this->assertSame(1, $legacyLeaderRow['legacy_contacted']);
        $this->assertSame(0.0, $legacyLeaderRow['achievement_pct']);

        Livewire::test(OwnerReports::class)
            ->set('startDate', $legacyDay)
            ->set('endDate', $legacyDay)
            ->assertSee('Mode Rekap Historis (Status Lama)')
            ->assertSee('Aktivitas Historis (Status Lama)');
    }

    public function test_owner_can_toggle_account_status_reset_password_and_monitor_superadmin_and_reservation_audit(): void
    {
        $team = Team::create(['name' => 'Tim Audit']);
        $owner = $this->owner();
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $leader = User::factory()->create([
            'name' => 'Leader Audit',
            'role' => User::ROLE_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'password' => 'old-password-123',
        ]);
        $contact = $this->contact($team);

        // Superadmin creates a team via existing controller -> recorded in audit_logs for Owner.
        $this->actingAs($superadmin)
            ->post(route('superadmin.teams.store'), ['name' => 'Tim Dari Superadmin'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $superadmin->id,
            'actor_role' => User::ROLE_SUPERADMIN,
            'action' => 'team_created',
            'target_label' => 'Tim Dari Superadmin',
        ]);

        // Asisten Marketing inputs a contact -> recorded in audit_logs for Owner.
        $assistant = User::factory()->create([
            'role' => User::ROLE_SUB_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);
        $assistant->teams()->sync([$team->id]);

        $this->actingAs($assistant)
            ->post(route('subleader.contacts.store'), [
                'company_name' => 'PT Asisten Audit',
                'phone' => '6281234500999',
                'city' => 'Jakarta',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $assistant->id,
            'actor_role' => User::ROLE_SUB_LEADER,
            'action' => 'assistant_contacts_input',
        ]);

        // Leader prepares a copy batch; Superadmin holds it using Stage 1 review service.
        $copyService = app(ContactCopyService::class);
        $batch = $copyService->prepare($leader, (string) Str::uuid(), [$contact->id]);
        app(CopyReservationReviewService::class)->resolve(
            $superadmin,
            $batch->id,
            'hold',
            'Pemeriksaan reservasi oleh superadmin pada tahap 1.'
        );

        $this->actingAs($owner);

        // Owner sees Superadmin config audit, CopyBatchEvent, and CopyBatch in Owner panel.
        $this->get(AuditLogResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Tim Dari Superadmin');

        $this->get(CopyBatchEventResource::getUrl('index'))
            ->assertOk()
            ->assertSee('admin_held');

        $this->get(ContactCopyBatchResource::getUrl('view', ['record' => $batch]))
            ->assertOk()
            ->assertSee('Pemeriksaan reservasi oleh superadmin pada tahap 1.')
            ->assertDontSee($contact->phone);

        // Owner cannot deactivate leader while batch is unresolved (review).
        Livewire::test(ListUsers::class)
            ->callTableAction('toggleActive', $leader)
            ->assertNotified();

        $this->assertTrue($leader->fresh()->isActive());

        // Superadmin closes conservatively (Stage 1 consume), then Owner can toggle & reset password.
        app(CopyReservationReviewService::class)->resolve(
            $superadmin,
            $batch->id,
            'consume',
            'Penutupan konservatif selesai diperiksa.'
        );

        Livewire::test(ListUsers::class)
            ->callTableAction('toggleActive', $leader)
            ->assertNotified();

        $this->assertFalse($leader->fresh()->isActive());

        Livewire::test(ListUsers::class)
            ->callTableAction('resetPassword', $leader)
            ->assertNotified();

        $this->assertTrue(Hash::check('toploker@01', $leader->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_deactivated', 'target_id' => $leader->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_password_reset', 'target_id' => $leader->id]);
    }

    public function test_owner_seeder_creates_active_owner_account_that_can_login(): void
    {
        $this->seed(OwnerSeeder::class);

        $owner = User::where('email', 'owner@example.com')->firstOrFail();

        $this->assertSame(User::ROLE_OWNER, $owner->role);
        $this->assertTrue($owner->isActive());

        $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'password123',
        ])->assertRedirect('/owner');

        $this->get('/owner')->assertOk();
    }
}
