<?php

namespace Tests\Feature\SubLeader;

use App\Filament\Assistant\Pages\AssistantArchive;
use App\Filament\Assistant\Pages\AssistantContacts;
use App\Filament\Assistant\Pages\AssistantDashboard;
use App\Models\Contact;
use App\Models\ContactHistory;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AssistantPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_breeze_login_navigation_fallback_and_logout(): void
    {
        $team = Team::create(['name' => 'Tim Asisten']);
        $assistant = User::factory()->create(['team_id' => $team->id]);

        $this->get('/asisten-marketing')->assertRedirect(route('login'));
        $this->post('/login', ['email' => $assistant->email, 'password' => 'password'])->assertRedirect('/asisten-marketing');
        $this->get('/dashboard')->assertRedirect('/asisten-marketing');
        $this->get('/asisten-marketing')->assertOk()->assertSee('Tim Asisten')->assertSee('Toploker')
            ->assertSee('Total semua nomor diinput')->assertSee('Total nomor diinput bulan ini')->assertSee('Input harian')
            ->assertSee(route('logout'))->assertDontSee('/marketing-utama/stok');
        $this->get('/asisten-marketing/input-nomor')->assertOk()->assertSee('Input satuan')->assertSee('Input massal')->assertSee('Import file');
        $this->get('/asisten-marketing/arsip')->assertOk()->assertSee('Riwayat Nomor Saya');
        $this->get('/asisten-marketing/profil')->assertOk()->assertSee('Ubah kata sandi');
        $this->get(route('subleader.dashboard.legacy'))->assertOk()->assertSee('Grafik Harian Asisten Marketing');
        $this->get(route('subleader.contacts.index'))->assertOk();
        $this->get(route('subleader.history.index'))->assertOk();

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/asisten-marketing/input-nomor')->assertRedirect(route('login'));
    }

    public function test_panel_and_writes_require_an_active_assistant_with_valid_assignments(): void
    {
        $team = Team::create(['name' => 'Tim Akses']);
        $paths = ['/asisten-marketing', '/asisten-marketing/input-nomor', '/asisten-marketing/arsip', '/asisten-marketing/profil'];

        foreach ([
            ['role' => User::ROLE_OWNER],
            ['role' => User::ROLE_SUPERADMIN],
            ['role' => User::ROLE_LEADER],
            ['is_active' => false],
            ['team_id' => null],
            ['marketing_channel' => User::MARKETING_CHANNEL_KERJA_MALAM],
            ['marketing_channel' => 'unknown'],
        ] as $attributes) {
            $user = User::factory()->create($attributes + ['role' => User::ROLE_SUB_LEADER, 'team_id' => $team->id]);
            $this->flushSession()->actingAs($user, 'web');

            foreach ($paths as $path) {
                $this->actingAs($user)->get($path)->assertForbidden();
            }
            $this->actingAs($user)->postJson(route('subleader.contacts.store'))->assertForbidden();
            $this->actingAs($user)->postJson(route('subleader.contacts.import'))->assertForbidden();
            $this->actingAs($user)->patchJson(route('subleader.profile.update'))->assertForbidden();
            $this->actingAs($user)->putJson(route('subleader.password.update'))->assertForbidden();
            $this->actingAs($user)->deleteJson(route('subleader.profile.destroy'))->assertForbidden();
        }

        $assistant = User::factory()->create(['team_id' => $team->id]);
        $this->flushSession()->actingAs($assistant, 'web');
        foreach (['/owner', '/admin', '/marketing-utama'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->postJson(route('leader.contacts.copy.prepare'))->assertForbidden();
        $this->patchJson(route('leader.contacts.bulk-status'))->assertForbidden();
        $this->get(route('leader.contacts.export'))->assertForbidden();
        $this->get(route('leader.activities.export'))->assertForbidden();
        $this->get(route('superadmin.activities.export'))->assertForbidden();
        $this->get('/asisten-marketing/arsip/export')->assertNotFound();
    }

    public function test_livewire_reauthorizes_a_saved_page_snapshot_after_access_is_revoked(): void
    {
        $team = Team::create(['name' => 'Tim Sesi']);
        $assistant = User::factory()->create();
        $assistant->teams()->attach($team);
        $page = $this->actingAs($assistant)->get('/asisten-marketing/input-nomor')->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML($page->getContent());
        $element = (new DOMXPath($dom))->query('//*[@*[name()="wire:snapshot"] and contains(concat(" ", normalize-space(@class), " "), " fi-page ")]')->item(0);
        $this->assertNotNull($element);
        $payload = ['components' => [[
            'snapshot' => $element->getAttribute('wire:snapshot'), 'updates' => (object) [],
            'calls' => [['path' => '', 'method' => 'mountAction', 'params' => ['inputSatuan']]],
        ]]];
        $headers = ['X-Livewire' => 'true', 'Referer' => url('/asisten-marketing/input-nomor')];

        $this->postJson(Livewire::getUpdateUri(), $payload, $headers)->assertOk();
        $assistant->teams()->detach($team);
        $this->postJson(Livewire::getUpdateUri(), $payload, $headers)->assertForbidden();
        $assistant->teams()->attach($team);
        $assistant->update(['is_active' => false]);
        $this->actingAs($assistant->fresh())->postJson(Livewire::getUpdateUri(), $payload, $headers)->assertForbidden();
        $assistant->update(['is_active' => true, 'role' => User::ROLE_LEADER, 'team_id' => $team->id]);
        $this->actingAs($assistant->fresh())->postJson(Livewire::getUpdateUri(), $payload, $headers)->assertForbidden();
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_active_and_archived_tables_and_dashboard_respect_author_and_team_boundaries(): void
    {
        $this->travelTo(now()->setDate(2026, 4, 15));
        $a = Team::create(['name' => 'Tim A']);
        $b = Team::create(['name' => 'Tim B']);
        $other = Team::create(['name' => 'Tim di luar penugasan']);
        $assistant = User::factory()->create(['team_id' => $other->id]);
        $assistant->teams()->attach([$a->id, $b->id]);
        $colleague = User::factory()->create(['team_id' => $a->id]);
        $mine = $this->contact($assistant, $a, 1);
        $secondary = $this->contact($assistant, $b, 2);
        $outside = $this->contact($assistant, $other, 3);
        $distinctAuthor = $this->contact($colleague, $a, 4, ['sub_leader_id' => $assistant->id]);
        $unassigned = $this->contact($assistant, $a, 5, ['team_id' => null]);
        $otherChannel = $this->contact($assistant, $a, 6, ['marketing_channel' => 'topmatch']);
        $archive = $this->archive($assistant, $a, 7);
        $archiveSecondary = $this->archive($assistant, $b, 8, ['archive_period' => '2026-02', 'input_by' => null]);
        $archiveOutside = $this->archive($assistant, $other, 9, ['archive_period' => '2026-03']);
        $archiveOtherAuthor = $this->archive($colleague, $a, 10);

        $this->actingAs($assistant);
        Filament::setCurrentPanel(Filament::getPanel('asisten-marketing'));
        Livewire::test(AssistantContacts::class)
            ->assertCanSeeTableRecords([$mine, $secondary])
            ->assertCanNotSeeTableRecords([$outside, $distinctAuthor, $unassigned, $otherChannel]);

        Livewire::test(AssistantArchive::class)
            ->assertCanSeeTableRecords([$archive, $archiveSecondary])
            ->assertCanNotSeeTableRecords([$archiveOutside, $archiveOtherAuthor])
            ->assertSet('tableRecordsPerPage', 20)
            ->set('tableRecordsPerPage', 10)->assertSet('tableRecordsPerPage', 10)
            ->filterTable('archive_period', '2026-01')->assertCanSeeTableRecords([$archive])->assertCanNotSeeTableRecords([$archiveSecondary])
            ->resetTableFilters()->searchTable($archiveSecondary->phone)->assertCanSeeTableRecords([$archiveSecondary])->assertCanNotSeeTableRecords([$archive]);

        $recap = AssistantDashboard::recap();
        $this->assertSame(5, $recap['stats']['contacts_total']);
        $this->assertSame(3, $recap['stats']['contacts_this_month']);
        $this->assertSame(3, array_sum($recap['subLeaderDailyData']));
        $this->assertSame(array_fill(0, 7, User::TARGET_SUB_LEADER), $recap['subLeaderDailyTargetData']);
        $this->assertSame($other->id, $assistant->fresh()->team_id);
        $this->assertSame([$a->id, $b->id], $assistant->inputTeamIds());
    }

    public function test_archive_evidence_is_scoped_to_its_team_and_uses_saved_actor_name(): void
    {
        $a = Team::create(['name' => 'Tim Arsip']);
        $b = Team::create(['name' => 'Tim Kedua']);
        $assistant = User::factory()->create(['team_id' => $a->id]);
        $assistant->teams()->attach([$a->id, $b->id]);
        $archive = $this->archive($assistant, $a, 1);
        $foreign = $this->archive(User::factory()->create(['team_id' => $a->id]), $a, 2);
        $actor = User::factory()->create(['name' => 'Nama Akun Saat Ini', 'role' => User::ROLE_LEADER, 'team_id' => $b->id]);
        foreach ([$a->id => 'Nama Terekam', $b->id => 'Bukti Tim Berbeda'] as $teamId => $name) {
            MarketingActivity::create([
                'activity_key' => 'test-evidence-'.$teamId, 'source' => 'legacy_status', 'original_contact_id' => $archive->contact_id,
                'team_id' => $teamId, 'user_id' => $actor->id, 'actor_id' => $actor->id, 'actor_name' => $name,
                'marketing_channel' => 'toploker', 'phone' => $archive->phone, 'normalized_phone' => null,
                'occurred_at' => now(), 'is_contacted' => true,
            ]);
        }

        $this->actingAs($assistant);
        Filament::setCurrentPanel(Filament::getPanel('asisten-marketing'));
        Livewire::test(AssistantArchive::class)
            ->mountAction(TestAction::make('evidence')->table($foreign))
            ->assertActionNotMounted();
        $component = Livewire::test(AssistantArchive::class)
            ->assertSee('Sudah Dihubungi / bukti tersimpan')
            ->mountAction(TestAction::make('evidence')->table($archive))->assertActionMounted()->instance();
        $evidence = $component->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('Nama Terekam', $evidence);
        $this->assertStringNotContainsString('Nama Akun Saat Ini', $evidence);
        $this->assertStringNotContainsString('Bukti Tim Berbeda', $evidence);
        $this->get(route('subleader.history.index'))->assertOk()->assertSee('Nama Terekam')->assertDontSee('Bukti Tim Berbeda');
    }

    public function test_archive_pagination_lists_only_personal_rows_in_reverse_archive_order(): void
    {
        $team = Team::create(['name' => 'Tim Pagination']);
        $assistant = User::factory()->create(['team_id' => $team->id]);
        $other = User::factory()->create(['team_id' => $team->id]);
        $oldest = $this->archive($assistant, $team, 1);
        foreach (range(2, 10) as $number) {
            $this->archive($assistant, $team, $number);
        }
        $newest = $this->archive($assistant, $team, 11, ['archive_period' => '2026-02']);
        $foreign = $this->archive($other, $team, 12, ['archive_period' => '2026-03']);

        $this->actingAs($assistant);
        Filament::setCurrentPanel(Filament::getPanel('asisten-marketing'));
        Livewire::test(AssistantArchive::class)
            ->set('tableRecordsPerPage', 10)
            ->assertCanSeeTableRecords([$newest])->assertCanNotSeeTableRecords([$oldest, $foreign])
            ->call('gotoPage', 2, 'page')
            ->assertCanSeeTableRecords([$oldest])->assertCanNotSeeTableRecords([$newest, $foreign]);
    }

    public function test_profile_forms_keep_breeze_validation_and_do_not_accept_assignment_fields(): void
    {
        $team = Team::create(['name' => 'Tim Profil']);
        $assistant = User::factory()->create(['team_id' => $team->id, 'marketing_channel' => 'topmatch']);
        $other = User::factory()->create();
        $this->actingAs($assistant)->get('/asisten-marketing/profil')->assertOk();
        $this->from('/asisten-marketing/profil');
        $this->patch(route('subleader.profile.update'), ['name' => 'Nama Baru', 'email' => $other->email])->assertSessionHasErrors('email');
        $this->patch(route('subleader.profile.update'), [
            'name' => 'Nama Baru', 'email' => 'asisten-baru@example.test',
            'role' => User::ROLE_OWNER, 'team_id' => null, 'marketing_channel' => 'kerja_malam',
        ])->assertRedirect('/asisten-marketing/profil')->assertSessionHas('status', 'profile-updated');
        $this->assertDatabaseHas('users', [
            'id' => $assistant->id, 'name' => 'Nama Baru', 'email' => 'asisten-baru@example.test', 'email_verified_at' => null,
            'role' => User::ROLE_SUB_LEADER, 'team_id' => $team->id, 'marketing_channel' => 'topmatch',
        ]);

        $this->from('/asisten-marketing/profil')->put(route('subleader.password.update'), [
            'current_password' => 'salah', 'password' => 'sandi-baru', 'password_confirmation' => 'beda',
        ])->assertSessionHasErrorsIn('updatePassword', ['current_password', 'password']);
        $this->from('/asisten-marketing/profil')->put(route('subleader.password.update'), [
            'current_password' => 'password', 'password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru',
        ])->assertRedirect('/asisten-marketing/profil')->assertSessionHas('status', 'password-updated');
        $this->assertTrue(Hash::check('sandi-baru', $assistant->fresh()->password));
        $this->get('/asisten-marketing/profil')->assertOk();
        $this->from('/asisten-marketing/profil')->delete(route('subleader.profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->delete(route('subleader.profile.destroy'), ['password' => 'sandi-baru'])->assertRedirect('/');
        $this->assertGuest();
    }

    private function contact(User $assistant, Team $team, int $number, array $attributes = []): Contact
    {
        $phone = '62812500'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);

        return Contact::create($attributes + [
            'contact_name' => 'Kontak '.$number, 'phone' => $phone, 'normalized_phone' => $phone,
            'period_key' => Contact::activePeriodKey(), 'team_id' => $team->id,
            'input_by' => $assistant->id, 'sub_leader_id' => $assistant->id, 'marketing_channel' => 'toploker',
        ]);
    }

    private function archive(User $assistant, Team $team, int $number, array $attributes = []): ContactHistory
    {
        $phone = '62812600'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);

        return ContactHistory::create($attributes + [
            'contact_id' => 800 + $number, 'contact_name' => 'Arsip '.$number, 'phone' => $phone, 'normalized_phone' => $phone,
            'archive_period' => '2026-01', 'archived_at' => '2026-02-01', 'original_created_at' => '2026-01-15',
            'team_id' => $team->id, 'input_by' => $assistant->id, 'sub_leader_id' => $assistant->id, 'marketing_channel' => 'topmatch',
        ]);
    }
}
