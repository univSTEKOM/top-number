<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\AdminDashboard;
use App\Filament\Admin\Pages\AdminImportContacts;
use App\Filament\Admin\Pages\AdminReports;
use App\Filament\Admin\Resources\ContactHistories\ContactHistoryResource;
use App\Filament\Admin\Resources\Contacts\ContactResource;
use App\Filament\Admin\Resources\CopyBatches\ContactCopyBatchResource;
use App\Filament\Admin\Resources\CopyBatches\Pages\ViewContactCopyBatch;
use App\Filament\Admin\Resources\MarketingActivities\MarketingActivityResource;
use App\Filament\Admin\Resources\MarketingActivities\Pages\ListMarketingActivities;
use App\Filament\Admin\Resources\NumberRequests\NumberRequestResource;
use App\Filament\Admin\Resources\Teams\Pages\CreateTeam;
use App\Filament\Admin\Resources\Teams\Pages\EditTeam;
use App\Filament\Admin\Resources\Teams\TeamResource;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\ContactHistory;
use App\Models\CopyBatchEvent;
use App\Models\MarketingActivity;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactCopyService;
use App\Services\DashboardRecapService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function superadmin(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'role' => User::ROLE_SUPERADMIN,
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
            'dedup_week' => Contact::activeDedupWeekKey(),
            'contact_name' => fake()->company(),
            'city' => 'Jakarta',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]));
    }

    public function test_dashboard_widget_queries_preserve_recap_results_without_loading_unneeded_data(): void
    {
        $admin = $this->superadmin();
        $team = Team::create(['name' => 'Tim Rekap']);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER, 'team_id' => $team->id, 'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER]);
        $assistant = User::factory()->create(['role' => User::ROLE_SUB_LEADER, 'team_id' => $team->id, 'leader_id' => $leader->id, 'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER]);
        $contact = $this->contact($team, ['input_by' => $assistant->id]);
        MarketingActivity::create([
            'activity_key' => 'copy:recap-widget-test',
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
        $request = Request::create('/dashboard', 'GET', [
            'leader_chart_date' => now()->toDateString(),
            'sub_leader_chart_date' => now()->toDateString(),
            'leader_chart_month' => now()->format('Y-m'),
        ]);
        $service = app(DashboardRecapService::class);
        $full = $service->getDashboardData($admin, $request);
        $overview = $service->getSuperAdminOverview($admin);
        $comparison = $service->getSuperAdminComparison($admin, $request);

        $this->assertNotNull($full['meta']['top_leader']);
        $this->assertNotNull($full['meta']['top_sub_leader']);
        $this->assertEquals($full['stats'], $overview['stats']);
        $this->assertEquals($full['meta']['top_leader'], $overview['meta']['top_leader']);
        $this->assertEquals($full['meta']['top_sub_leader'], $overview['meta']['top_sub_leader']);
        foreach ($comparison as $key => $value) {
            $this->assertEquals($full[$key], $value, "Mismatch in {$key}");
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $monthly = $service->getSuperAdminMonthlyTotals($admin, $request);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertEquals($full['monthlyTotalsData'], $monthly);
        $this->assertSame(1, $queryCount);
    }

    public function test_superadmin_can_access_admin_panel_and_all_resources_while_other_roles_are_denied(): void
    {
        $team = Team::create(['name' => 'Tim Operasional']);
        $superadmin = $this->superadmin(['password' => 'admin-pass-123']);
        $owner = User::factory()->create(['role' => User::ROLE_OWNER, 'is_active' => true]);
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
            'contact_id' => 50001,
            'contact_name' => 'PT Arsip Admin',
            'phone' => '628199990001',
            'normalized_phone' => '628199990001',
            'period_key' => '2026-01',
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'archive_period' => '2026-01',
            'archived_at' => now()->subMonth(),
            'original_created_at' => now()->subMonths(2),
        ]);
        $activity = MarketingActivity::create([
            'activity_key' => 'copy:admin-test-1',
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
            'amount' => 3,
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
        CopyBatchEvent::create([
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

        // Login redirects Superadmin to /admin, while guest cannot access /admin.
        $this->get('/admin')->assertRedirect(route('login'));
        $this->post('/login', [
            'email' => $superadmin->email,
            'password' => 'admin-pass-123',
        ])->assertRedirect('/admin');
        $this->post('/logout')->assertRedirect('/');

        $adminUrls = [
            '/admin',
            '/admin/profile',
            AdminImportContacts::getUrl(),
            AdminReports::getUrl(),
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
        ];

        $this->flushSession();
        $this->actingAs($superadmin);
        foreach ($adminUrls as $url) {
            $this->get($url)->assertOk();
        }

        // Superadmin cannot view or mutate Owner or other Superadmin accounts on /admin/users, nor access /owner.
        $this->get(UserResource::getUrl('view', ['record' => $owner]))->assertNotFound();
        $this->get(UserResource::getUrl('edit', ['record' => $owner]))->assertNotFound();
        $this->assertFalse(UserResource::canView($owner));
        $this->assertFalse(UserResource::canEdit($owner));
        $this->assertFalse(UserResource::canDelete($owner));
        $this->get('/owner')->assertForbidden();

        // Owner, Marketing Utama, and Asisten Marketing are blocked from /admin.
        foreach ([$owner, $leader, $assistant] as $nonAdmin) {
            $this->flushSession();
            $this->actingAs($nonAdmin);
            foreach ($adminUrls as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->assertFalse(AdminDashboard::canAccess());
            $this->assertFalse(AdminImportContacts::canAccess());
            $this->assertFalse(AdminReports::canAccess());
        }
    }

    public function test_superadmin_can_manage_teams_and_marketing_users_with_channel_and_copy_lock_rules(): void
    {
        $teamA = Team::create(['name' => 'Tim Alpha']);
        $teamB = Team::create(['name' => 'Tim Beta']);
        $superadmin = $this->superadmin();

        $this->actingAs($superadmin);

        Livewire::test(CreateTeam::class)
            ->fillForm(['name' => 'Tim Gamma'])
            ->call('create')
            ->assertHasNoFormErrors();

        $teamC = Team::where('name', 'Tim Gamma')->firstOrFail();

        Livewire::test(EditTeam::class, ['record' => $teamC->getRouteKey()])
            ->fillForm(['name' => 'Tim Gamma Updated'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('audit_logs', ['action' => 'team_created', 'target_label' => 'Tim Gamma']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team_updated', 'target_label' => 'Tim Gamma Updated']);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Leader Baru',
                'email' => 'leader.baru@example.com',
                'role' => User::ROLE_LEADER,
                'is_active' => true,
                'password' => 'password123',
                'marketing_channel' => User::MARKETING_CHANNEL_KERJA_MALAM,
                'team_id' => (string) $teamA->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $leader = User::where('email', 'leader.baru@example.com')->firstOrFail();
        $this->assertSame(User::MARKETING_CHANNEL_KERJA_MALAM, $leader->marketing_channel);
        $this->assertSame($teamA->id, $leader->team_id);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Asisten Baru',
                'email' => 'asisten.baru@example.com',
                'role' => User::ROLE_SUB_LEADER,
                'is_active' => true,
                'password' => 'password123',
                'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
                'team_ids' => [(string) $teamA->id, (string) $teamB->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $assistant = User::where('email', 'asisten.baru@example.com')->firstOrFail();
        $this->assertEqualsCanonicalizing([$teamA->id, $teamB->id], $assistant->inputTeamIds());

        // Pending reservation prevents team/channel reassignment and deletion.
        $contact = $this->contact($teamA);
        $copyService = app(ContactCopyService::class);
        $batch = $copyService->prepare($leader, (string) Str::uuid(), [$contact->id]);

        Livewire::test(EditUser::class, ['record' => $leader->getRouteKey()])
            ->fillForm([
                'name' => 'Leader Baru',
                'email' => $leader->email,
                'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
                'team_id' => (string) $teamB->id,
                'is_active' => true,
            ])
            ->call('save')
            ->assertHasFormErrors(['team_id']);

        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $leader);
        $this->assertDatabaseHas('users', ['id' => $leader->id]);

        $copyService->cancel($leader, $batch->id);

        Livewire::test(EditUser::class, ['record' => $leader->getRouteKey()])
            ->fillForm([
                'name' => 'Leader Baru Updated',
                'email' => $leader->email,
                'marketing_channel' => User::MARKETING_CHANNEL_TOPMATCH,
                'team_id' => (string) $teamB->id,
                'is_active' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($teamB->id, $leader->fresh()->team_id);
        $this->assertSame(User::MARKETING_CHANNEL_TOPMATCH, $leader->fresh()->marketing_channel);
        // Existing contact ownership does not change when leader team changes.
        $this->assertSame($teamA->id, $contact->fresh()->team_id);

        Livewire::test(ListUsers::class)
            ->callTableAction('resetPassword', $leader);
        $this->assertTrue(Hash::check('toploker@01', $leader->fresh()->password));

        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $assistant);
        $this->assertDatabaseMissing('users', ['id' => $assistant->id]);
    }

    public function test_superadmin_can_import_contacts_export_activities_and_resolve_reservations_via_stage1_service(): void
    {
        $team = Team::create(['name' => 'Tim Import']);
        $superadmin = $this->superadmin();
        $leader = User::factory()->create([
            'role' => User::ROLE_LEADER,
            'team_id' => $team->id,
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
        ]);

        $this->actingAs($superadmin);

        // Import contacts via Filament AdminImportContacts page.
        $csv = implode("\n", [
            'nama_perusahaan,phone,kota',
            'PT Filament Maju,6281234500111,Semarang',
            'PT Filament Sukses,6281234500222,Solo',
            'PT Provinsi,6281234500333,Jawa Tengah',
        ]);
        $file = UploadedFile::fake()->createWithContent('import.csv', $csv);

        Livewire::test(AdminImportContacts::class)
            ->set('teamId', (string) $team->id)
            ->set('leaderId', (string) $leader->id)
            ->set('file', $file)
            ->call('submitImport')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('contacts', [
            'contact_name' => 'PT Filament Maju',
            'normalized_phone' => '6281234500111',
            'team_id' => $team->id,
            'input_by' => $superadmin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contacts_imported']);

        // Leader reserves one imported contact; Superadmin resolves conservatively using Stage 1 service.
        $importedContact = Contact::where('normalized_phone', '6281234500111')->firstOrFail();
        $copyService = app(ContactCopyService::class);
        $batch = $copyService->prepare($leader, (string) Str::uuid(), [$importedContact->id]);
        $attemptId = (string) Str::uuid();
        $copyService->startAttempt($leader, $batch->id, $attemptId);

        Livewire::test(ViewContactCopyBatch::class, ['record' => $batch->getRouteKey()])
            ->callAction('resolveBatch', [
                'action' => 'consume',
                'reason' => 'Tutup konservatif dari panel Superadmin Filament karena hasil clipboard belum pasti.',
                'acknowledged' => true,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('consumed', $batch->fresh()->status);
        $this->assertTrue($importedContact->fresh()->is_contacted);
        $this->assertDatabaseHas('marketing_activities', [
            'source' => 'administrative_hold',
            'original_contact_id' => $importedContact->id,
        ]);

        // Confirmed copy + legacy status reports and CSV exports remain accurate.
        $otherContact = Contact::where('normalized_phone', '6281234500222')->firstOrFail();
        $copyBatch = $copyService->prepare($leader, (string) Str::uuid(), [$otherContact->id]);
        $copyAttempt = (string) Str::uuid();
        $copyService->startAttempt($leader, $copyBatch->id, $copyAttempt);
        $copyService->complete($leader, $copyBatch->id, now()->toIso8601String(), $copyAttempt);

        Livewire::test(AdminReports::class)
            ->call('applyDatePreset', '30d')
            ->assertSee($leader->name)
            ->call('exportCsv')
            ->assertFileDownloaded();

        Livewire::test(ListMarketingActivities::class)
            ->callAction('exportActivities')
            ->assertFileDownloaded();
    }
}
