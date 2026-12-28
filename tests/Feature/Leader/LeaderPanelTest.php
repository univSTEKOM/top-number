<?php

namespace Tests\Feature\Leader;

use App\Filament\Leader\Pages\LeaderArchive;
use App\Filament\Leader\Pages\LeaderAssistantInputs;
use App\Filament\Leader\Pages\LeaderNumberRequests;
use App\Filament\Leader\Pages\LeaderStock;
use App\Models\Contact;
use App\Models\ContactHistory;
use App\Models\MarketingActivity;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\DashboardRecapService;
use DOMDocument;
use DOMXPath;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class LeaderPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_login_dashboard_and_profile_use_the_leader_panel(): void
    {
        $team = Team::create(['name' => 'Tim Profil']);
        $other = Team::create(['name' => 'Tim Lain']);
        $leader = $this->leader($team, 'topmatch');

        $this->post('/login', ['email' => $leader->email, 'password' => 'password'])->assertRedirect('/marketing-utama');
        $this->get(route('dashboard'))->assertRedirect('/marketing-utama');
        $this->get(route('leader.dashboard.legacy'))->assertOk()
            ->assertViewHas('mainTargetData', ['target' => 200, 'contacted' => 0, 'remaining' => 200, 'progress' => 0]);

        $this->patch(route('profile.update', ['panel' => 'leader']), [
            'name' => 'Nama Diperbarui', 'email' => $leader->email,
            'team_id' => $other->id, 'marketing_channel' => 'kerja_malam', 'role' => 'superadmin',
        ])->assertRedirect('/marketing-utama/profil');
        $this->assertDatabaseHas('users', [
            'id' => $leader->id, 'name' => 'Nama Diperbarui',
            'team_id' => $team->id, 'marketing_channel' => 'topmatch', 'role' => 'leader',
        ]);
    }

    public function test_livewire_rechecks_assignment_on_direct_table_updates(): void
    {
        $team = Team::create(['name' => 'Tim Livewire']);
        $leader = $this->leader($team, 'toploker');
        $contact = $this->contact($team, ['contact_name' => 'Stok sebelum role berubah']);
        $page = $this->actingAs($leader)->get('/marketing-utama/stok')->assertOk()->assertSee($contact->contact_name);
        $dom = new DOMDocument;
        @$dom->loadHTML($page->getContent());
        $element = (new DOMXPath($dom))->query('//*[@*[name() = "wire:snapshot"] and contains(concat(" ", normalize-space(@class), " "), " fi-page ")]')->item(0);
        $this->assertNotNull($element);
        $payload = ['components' => [[
            'snapshot' => $element->getAttribute('wire:snapshot'), 'updates' => (object) [],
            'calls' => [['path' => '', 'method' => 'getAllSelectableTableRecordKeys', 'params' => []]],
        ]]];
        $uri = Livewire::getUpdateUri();
        $headers = ['X-Livewire' => 'true', 'Referer' => route('filament.leader.pages.stok')];

        $this->postJson($uri, $payload, $headers)->assertOk();
        $leader->update(['marketing_channel' => 'unknown']);
        $this->actingAs($leader->fresh())->postJson($uri, $payload, $headers)->assertForbidden();
    }

    public function test_panel_and_backend_access_require_an_active_assigned_leader(): void
    {
        $team = Team::create(['name' => 'Tim Operasional']);
        $paths = ['/marketing-utama', '/marketing-utama/stok', '/marketing-utama/aktivitas', '/marketing-utama/aktivitas/input-asisten', '/marketing-utama/arsip', '/marketing-utama/tim', '/marketing-utama/permintaan', '/marketing-utama/profil'];
        $this->get($paths[0])->assertRedirect(route('login'));

        foreach ([null, 'toploker', 'topmatch', 'kerja_malam'] as $channel) {
            $leader = $this->leader($team, $channel);
            foreach ($paths as $path) {
                $this->actingAs($leader)->get($path)->assertOk();
            }
            foreach (['/owner', '/admin', '/sub-leader/contacts'] as $path) {
                $this->assertSame(403, $this->get($path)->status(), $path);
            }
            $this->get(route('superadmin.copy-batches.index'))->assertForbidden();
        }

        foreach ([
            ['role' => 'owner'],
            ['role' => 'superadmin'],
            ['role' => 'sub_leader'],
            ['marketing_channel' => 'unknown'],
            ['team_id' => null],
            ['is_active' => false],
        ] as $attributes) {
            $user = User::factory()->create($attributes + ['role' => 'leader', 'team_id' => $team->id]);
            foreach ($paths as $path) {
                $this->actingAs($user)->get($path)->assertForbidden();
            }
            $this->postJson(route('leader.contacts.copy.prepare'))->assertForbidden();
        }
    }

    public function test_assistant_input_history_uses_live_and_archived_contacts_in_the_leaders_team(): void
    {
        $team = Team::create(['name' => 'Tim Input']);
        $otherTeam = Team::create(['name' => 'Tim Tujuan Lain']);
        $leader = $this->leader($team, 'kerja_malam');
        $assistant = User::factory()->create(['role' => 'sub_leader', 'name' => 'Rani Asisten', 'marketing_channel' => 'topmatch']);
        $assistant->teams()->attach([$team->id, $otherTeam->id]);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $archived = ContactHistory::create([
            'contact_id' => 800, 'contact_name' => 'Input Bulan Lalu', 'city' => 'Bandung', 'phone' => '628123456781',
            'team_id' => $team->id, 'marketing_channel' => 'toploker', 'sub_leader_id' => $assistant->id,
            'archive_period' => now()->subMonthNoOverflow()->format('Y-m'), 'archived_at' => now(),
            'original_created_at' => now()->subMonthNoOverflow()->startOfDay(),
        ]);
        $this->actingAs($assistant)->from(route('subleader.contacts.index'))->post(route('subleader.contacts.store'), [
            'entries' => "Input Tim Ini,628123456782\nInput Tim Lain,628123456783",
        ])->assertSessionHas('success');
        $adminInput = $this->contact($team, ['contact_name' => 'Import Superadmin', 'input_by' => $admin->id, 'sub_leader_id' => $assistant->id]);
        $live = Contact::firstWhere('contact_name', 'Input Tim Ini');
        $url = route('filament.leader.pages.aktivitas.input-asisten');

        $this->actingAs($leader)->get('/marketing-utama/aktivitas')->assertOk()->assertSee($url);
        $this->get('/marketing-utama/arsip')->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('Rani Asisten')->assertSee($archived->contact_name)->assertSee($live->contact_name)
            ->assertSee('****6782')->assertDontSee($live->phone)->assertDontSee($adminInput->contact_name)->assertDontSee('Input Tim Lain');

        $this->asLeaderPanel();
        $history = Livewire::test(LeaderAssistantInputs::class)
            ->searchTable('Rani')->assertSee($archived->contact_name)->assertSee($live->contact_name)
            ->filterTable('assistant_id', $assistant->id)
            ->filterTable('input_date', ['from' => today()->toDateString(), 'until' => today()->toDateString()])
            ->assertSee($live->contact_name)->assertDontSee($archived->contact_name);
        $this->assertSame(['live:'.$live->id], $history->instance()->getTableRecords()->pluck('id')->all());
        $this->assertDatabaseCount('marketing_activities', 0);
    }

    public function test_shared_stock_selection_current_page_export_and_reservations_match_blade(): void
    {
        $team = Team::create(['name' => 'Tim A']);
        $other = Team::create(['name' => 'Tim B']);
        $leader = $this->leader($team, 'topmatch');
        $peer = $this->leader($team, 'kerja_malam');
        $outsider = $this->leader($other, 'toploker');
        $rows = collect();
        for ($i = 0; $i < 14; $i++) {
            $contact = $this->contact($team, ['contact_name' => 'Stok A '.$i]);
            $contact->forceFill(['created_at' => now()->subSeconds(20 - $i)])->save();
            $rows->push($contact);
        }
        $foreign = $this->contact($other, ['contact_name' => 'Stok B rahasia']);
        $invalid = $this->contact($team, ['contact_name' => 'Nomor invalid', 'phone' => 'invalid', 'normalized_phone' => 'invalid-'.Str::uuid()]);
        $reserved = $rows[13];
        $claimed = $rows[12];
        $this->actingAs($leader);
        $completed = (string) Str::uuid();
        $attempt = (string) Str::uuid();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $completed, 'contact_ids' => [$claimed->id]])->assertOk();
        $this->postJson(route('leader.contacts.copy.start', $completed), ['attempt_id' => $attempt])->assertOk();
        $payload = ['attempt_id' => $attempt, 'copied_at' => now()->toISOString()];
        $this->postJson(route('leader.contacts.copy.complete', $completed), $payload)->assertOk();
        $this->postJson(route('leader.contacts.copy.complete', $completed), $payload)->assertOk();
        $pending = (string) Str::uuid();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => $pending, 'contact_ids' => [$reserved->id]])->assertOk();
        $this->postJson(route('superadmin.copy-batches.resolve', $pending))->assertForbidden();

        $filters = ['per_page' => 10];
        $this->get(route('leader.contacts.index', $filters))->assertOk()
            ->assertViewHas('contacts', fn ($data) => $data->total() === 15);
        $this->get(route('filament.leader.pages.stok', $filters))->assertOk()
            ->assertSee($pending)->assertSee('Sedang dicopy')->assertSee('Perlu verifikasi nomor lama')
            ->assertDontSee($claimed->phone)->assertDontSee($foreign->contact_name);
        $this->actingAs($peer)->get(route('filament.leader.pages.stok', $filters))->assertOk()
            ->assertDontSee($pending)->assertSee('Sudah Dihubungi');

        $this->asLeaderPanel();
        $table = Livewire::withQueryParams($filters)->test(LeaderStock::class)
            ->assertSuccessful()->assertCanSeeTableRecords([$reserved, $claimed, $invalid])
            ->assertCanNotSeeTableRecords([$foreign, $rows[0]]);
        $keys = $table->instance()->getAllSelectableTableRecordKeys();
        $this->assertSame($rows->slice(5, 7)->pluck('id')->reverse()->values()->map(strval(...))->all(), $keys);
        $table->call('setPage', 2)->assertCanSeeTableRecords([$rows[0]])
            ->assertCanNotSeeTableRecords([$reserved, $claimed, $invalid]);
        $this->assertCount(5, $table->instance()->getAllSelectableTableRecordKeys());

        $csv = $this->get(route('leader.contacts.export', ['q' => $reserved->contact_name]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Sedang dicopy', $csv);
        $this->assertStringNotContainsString($reserved->phone, $csv);
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => Str::uuid(), 'contact_ids' => [$foreign->id]])->assertNotFound();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => Str::uuid(), 'contact_ids' => [$claimed->id]])->assertConflict();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => Str::uuid(), 'contact_ids' => [$reserved->id]])->assertConflict();
        $this->postJson(route('leader.contacts.copy.prepare'), ['request_id' => Str::uuid(), 'contact_ids' => [$invalid->id]])->assertUnprocessable();
        $this->actingAs($outsider)->get('/marketing-utama/stok')->assertOk()->assertDontSee($reserved->contact_name);
        $this->assertDatabaseCount('marketing_activities', 1);
    }

    public function test_reports_keep_snapshots_and_personal_targets_use_only_the_assigned_channel(): void
    {
        $team = Team::create(['name' => 'Tim Laporan']);
        $other = Team::create(['name' => 'Tim Tertutup']);
        $leader = $this->leader($team, 'topmatch');
        $former = $this->leader($team, 'toploker');
        $foreign = $this->leader($other, 'topmatch');
        $this->travelTo(now()->startOfDay()->addHour());
        $this->activity($leader, ['actor_name' => 'Snapshot pribadi', 'phone' => '628123456781', 'contact_name' => 'Salinan pribadi hari ini']);
        $this->activity($leader, ['marketing_channel' => 'toploker']);
        $this->activity($leader, ['occurred_at' => now()->subHours(2), 'contact_name' => 'Salinan kemarin']);
        $this->activity($leader, ['occurred_at' => now()->subDays(2), 'contact_name' => 'Salinan dua hari lalu']);
        $this->activity($leader, ['occurred_at' => now()->subDays(3), 'contact_name' => 'Salinan di riwayat lengkap']);
        $this->activity($leader, ['source' => 'administrative_hold']);
        $this->activity($leader, ['source' => 'clipboard_copy', 'is_contacted' => false]);
        $this->activity($former, ['actor_name' => 'Snapshot akun dihapus', 'phone' => '628123456782']);
        $this->activity($foreign, ['actor_name' => 'Snapshot luar tim']);
        $former->delete();

        Livewire::withoutLazyLoading();
        $this->actingAs($leader)->get('/marketing-utama')->assertOk()->assertSeeInOrder([
            'Copy hari ini', 'Pencapaian target harian', 'Sisa 199 nomor', 'Stok siap copy',
            'Copy terbaru', 'Lihat riwayat', 'Salinan pribadi hari ini', 'Salinan kemarin', 'Salinan dua hari lalu',
            'Grafik aktivitas', 'Copy terkonfirmasi', 'Target harian 200', 'Copy per Marketing Utama',
        ])->assertDontSee('Salinan di riwayat lengkap')->assertDontSee('fi-section-collapse-btn');
        $recap = app(DashboardRecapService::class);
        $data = $recap->getDashboardData($leader, request());
        $this->assertSame(['target' => 200, 'contacted' => 1, 'remaining' => 199, 'progress' => 1], $data['mainTargetData']);
        $this->assertSame([$data['mainTargetData']], $recap->getLeaderDailyPerformance($leader, today()->toDateString(), today()->toDateString())->values()->all());
        $this->get('/marketing-utama/aktivitas')->assertOk()
            ->assertSee('Snapshot akun dihapus')->assertSee('Snapshot pribadi')->assertDontSee('Snapshot luar tim')
            ->assertSee('628123456781')->assertDontSee('628123456782');
        $this->get('/marketing-utama/aktivitas?channel=kerja_malam')->assertOk()->assertDontSee('Snapshot akun dihapus');
        $leader->update(['name' => 'Nama baru', 'marketing_channel' => 'kerja_malam']);
        $this->get('/marketing-utama/aktivitas')->assertOk()->assertSee('Snapshot pribadi');
        $this->get('/marketing-utama/aktivitas?channel=topmatch')->assertOk()->assertSee('Performa pribadi · Topmatch');
        $this->assertSame(0, $recap->getDashboardData($leader, request())['mainTargetData']['contacted']);
    }

    public function test_scoped_team_archive_and_request_actions(): void
    {
        $team = Team::create(['name' => 'Tim Saya']);
        $source = Team::create(['name' => 'Tim Sumber']);
        $other = Team::create(['name' => 'Tim lain']);
        $leader = $this->leader($team, null);
        $sourceLeader = $this->leader($source, 'kerja_malam');
        $outsider = $this->leader($other, 'topmatch');
        $assistant = User::factory()->create(['team_id' => $other->id, 'name' => 'Asisten pivot']);
        $assistant->teams()->attach($team);
        $local = ContactHistory::create(['contact_id' => 900, 'phone' => '628123456789', 'team_id' => $team->id, 'archive_period' => '2026-01', 'archived_at' => now()]);
        $foreign = ContactHistory::create(['contact_id' => 901, 'phone' => '628123456788', 'team_id' => $other->id, 'archive_period' => '2026-01', 'archived_at' => now()]);

        $this->actingAs($leader)->get('/marketing-utama/tim')->assertOk()->assertSee('Asisten pivot')->assertDontSee($outsider->name);
        $this->asLeaderPanel();
        Livewire::test(LeaderArchive::class)->assertCanSeeTableRecords([$local])->assertCanNotSeeTableRecords([$foreign])
            ->mountAction(TestAction::make('evidence')->table($local))->assertActionMounted();
        $response = $this->from('/marketing-utama/permintaan')->post(route('leader.requests.store'), [
            'recipient_team_id' => $source->id, 'amount' => 1, 'message' => 'Butuh stok tim',
        ]);
        $response->assertRedirect('/marketing-utama/permintaan')->assertSessionHas('success');
        $record = NumberRequest::sole();
        $this->contact($source, ['contact_name' => 'Akan dipindah']);
        $this->actingAs($outsider)->patchJson(route('leader.requests.approve', $record))->assertForbidden();
        $this->asLeaderPanel();
        Livewire::test(LeaderNumberRequests::class)->assertCanNotSeeTableRecords([$record]);
        $this->actingAs($sourceLeader);
        Livewire::test(LeaderNumberRequests::class)->assertCanSeeTableRecords([$record])
            ->mountAction(TestAction::make('approve')->table($record))->assertActionMounted();
        $this->from('/marketing-utama/permintaan')->patch(route('leader.requests.approve', $record), ['response_message' => 'Disetujui'])
            ->assertRedirect('/marketing-utama/permintaan')->assertSessionHas('success');
        $this->assertDatabaseHas('contacts', ['contact_name' => 'Akan dipindah', 'team_id' => $team->id]);
        $this->assertDatabaseHas('number_request_logs', ['number_request_id' => $record->id, 'status' => 'approved']);
    }

    private function asLeaderPanel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('leader'));
    }

    private function leader(Team $team, ?string $channel): User
    {
        return User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => $channel]);
    }

    private function contact(Team $team, array $attributes = []): Contact
    {
        $phone = fake()->unique()->numerify('628##########');

        return Contact::create($attributes + [
            'team_id' => $team->id, 'period_key' => Contact::activePeriodKey(), 'phone' => $phone, 'normalized_phone' => $phone,
            'marketing_channel' => 'toploker',
        ]);
    }

    private function activity(User $leader, array $attributes = []): MarketingActivity
    {
        return MarketingActivity::create($attributes + [
            'activity_key' => (string) Str::uuid(), 'source' => 'clipboard_copy', 'actor_id' => $leader->id, 'user_id' => $leader->id,
            'actor_name' => $leader->name, 'team_id' => $leader->team_id, 'marketing_channel' => $leader->effectiveMarketingChannel(),
            'occurred_at' => now(), 'is_contacted' => true, 'phone' => '628123456789',
        ]);
    }
}
