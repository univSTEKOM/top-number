<?php

namespace Tests\Feature\SubLeader;

use App\Filament\Assistant\Pages\AssistantArchive;
use App\Filament\Assistant\Pages\AssistantContacts;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\ContactHistory;
use App\Models\Team;
use App\Models\User;
use App\Services\SystemAuditService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class AssistantPanelInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_input_uses_one_pivot_team_then_primary_team_fallback_and_ignores_forged_attribution(): void
    {
        [$assistant, $first, $second] = $this->assistant();
        $other = Team::create(['name' => 'Tim yang tidak ditugaskan']);
        $assistant->teams()->detach($second);

        Livewire::test(AssistantContacts::class)->callAction('inputSatuan', data: [
            'company_name' => 'PT Satuan', 'phone' => '+62 812 3456 7890', 'city' => '  bekasi ',
            'team_id' => $other->id, 'marketing_channel' => 'kerja_malam', 'input_by' => 999,
        ])->assertHasNoActionErrors()->assertNotified('Hasil input nomor')->assertSee('PT Satuan');

        $this->assertDatabaseHas('contacts', [
            'contact_name' => 'PT Satuan', 'phone' => '6281234567890', 'normalized_phone' => '6281234567890', 'city' => 'Bekasi',
            'team_id' => $first->id, 'marketing_channel' => 'toploker', 'input_by' => $assistant->id,
            'sub_leader_id' => $assistant->id, 'leader_id' => null, 'status' => Contact::STATUS_UNCONTACTED,
        ]);
        $this->assertDatabaseMissing('contacts', ['team_id' => $other->id]);

        $assistant->teams()->detach();
        Livewire::test(AssistantContacts::class)->callAction('inputSatuan', data: [
            'company_name' => 'PT Fallback', 'phone' => '081234567891', 'city' => 'Solo',
        ])->assertHasNoActionErrors()->assertSee('PT Fallback');
        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT Fallback', 'team_id' => $second->id]);
        $this->assertSame($second->id, $assistant->fresh()->team_id);
        $this->assertDatabaseCount('team_user', 0);
    }

    public function test_livewire_reports_required_fields_invalid_phone_invalid_city_and_bad_batch(): void
    {
        $this->assistant();
        Livewire::test(AssistantContacts::class)
            ->callAction('inputSatuan', data: [])->assertHasActionErrors(['company_name', 'phone', 'city']);
        Livewire::test(AssistantContacts::class)
            ->callAction('inputSatuan', data: ['company_name' => 'X', 'phone' => '081234567890', 'city' => 'Solo'])->assertHasActionErrors(['company_name']);
        Livewire::test(AssistantContacts::class)
            ->callAction('inputSatuan', data: ['company_name' => 'PT A', 'phone' => '123', 'city' => 'Solo'])->assertHasActionErrors(['phone']);
        Livewire::test(AssistantContacts::class)
            ->callAction('inputSatuan', data: ['company_name' => 'PT A', 'phone' => '081234567890', 'city' => 'Jawa Barat'])->assertHasActionErrors(['city']);
        Livewire::test(AssistantContacts::class)
            ->callAction('inputMassal', data: ['entries' => 'PT A, 081234567890'])->assertHasActionErrors(['entries']);
        $this->assertDatabaseCount('contacts', 0);
        $this->assertDatabaseCount('contact_phone_reservations', 0);
    }

    public function test_pasted_toploker_rows_keep_comma_in_company_and_distribute_valid_rows_only(): void
    {
        [$assistant, $first, $second] = $this->assistant();
        Livewire::test(AssistantContacts::class)->callAction('inputMassal', data: [
            'entries' => "PT Maju, Tbk, 081234567890, solo\r\nPT Sentosa; 081234567891; Bekasi\nPT Sama | +6281234567890 | Solo\nPT Ditolak, 081234567892, Jawa Tengah\nPT Pendek, 123, Bekasi",
        ])->assertHasNoActionErrors()->assertNotified('Hasil input nomor')->assertSee('PT Maju, Tbk')->assertSee('PT Sentosa');

        $this->assertDatabaseCount('contacts', 2);
        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT Maju, Tbk', 'team_id' => $first->id, 'city' => 'Solo']);
        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT Sentosa', 'team_id' => $second->id, 'city' => 'Bekasi']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $assistant->id, 'action' => 'assistant_contacts_input']);
        $audit = AuditLog::where('action', 'assistant_contacts_input')->firstOrFail();
        $this->assertSame([
            'channel' => 'toploker', 'created' => 2, 'skipped_duplicate' => 1, 'skipped_invalid' => 2,
        ], $audit->new_values);
    }

    public function test_topmatch_single_paste_and_csv_import_use_team_assignments_without_requiring_city(): void
    {
        [$assistant, $first, $second] = $this->assistant('topmatch');

        Livewire::test(AssistantContacts::class)
            ->callAction('inputSatuan', data: ['company_name' => 'PT Topmatch', 'phone' => '081234567890'])
            ->assertHasNoActionErrors()->assertSee('PT Topmatch');
        Livewire::test(AssistantContacts::class)->callAction('inputMassal', data: [
            'entries' => "PT Awal | 081234567891\rPT Kedua; 081234567892\n,081234567893",
        ])->assertHasNoActionErrors()->assertSee('PT Kedua');
        $response = $this->from('/asisten-marketing/input-nomor')->post(route('subleader.contacts.import'), [
            'file' => UploadedFile::fake()->createWithContent('topmatch.csv', "name,phone\nPT Impor Satu,081234567894\nPT Impor Dua,081234567895\n,081234567896"),
        ]);
        $response->assertRedirect('/asisten-marketing/input-nomor')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Import Topmatch selesai. Total: 3, Berhasil: 2, Duplikat: 0, Tidak valid / tanpa nama perusahaan: 1.');
        $this->get('/asisten-marketing/input-nomor')->assertOk()->assertSee('PT Impor Dua');
        $this->assertDatabaseCount('contacts', 5);
        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT Topmatch', 'team_id' => $first->id, 'city' => null, 'marketing_channel' => 'topmatch']);
        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT Kedua', 'team_id' => $second->id, 'input_by' => $assistant->id]);
        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT Impor Dua', 'team_id' => $second->id, 'input_by' => $assistant->id]);
    }

    public function test_toploker_xlsx_import_reports_invalid_rows_and_preserves_city(): void
    {
        [, $first] = $this->assistant();
        $this->from('/asisten-marketing/input-nomor')->post(route('subleader.contacts.import'), [
            'file' => new UploadedFile(base_path('tests/Fixtures/assistant-contacts.xlsx'), 'input.xlsx', test: true),
        ])->assertRedirect('/asisten-marketing/input-nomor')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Import selesai. Total: 2, Berhasil: 1, Duplikat: 0, Tidak valid / data tidak lengkap: 1. | Distribusi: '.$first->name.': 1');

        $this->assertDatabaseHas('contacts', ['contact_name' => 'PT File', 'city' => 'Semarang', 'team_id' => $first->id]);
        $this->assertDatabaseCount('contacts', 1);
        $this->from('/asisten-marketing/input-nomor')->post(route('subleader.contacts.import'), [
            'file' => UploadedFile::fake()->createWithContent('tanpa-baris.csv', 'name,phone,city'),
        ])->assertSessionHasErrors('file');
    }

    public function test_duplicate_is_global_and_expires_at_the_calendar_date_boundary(): void
    {
        $this->travelTo(Carbon::parse('2026-04-01 23:59:00'));
        [$assistant] = $this->assistant();
        $other = Team::create(['name' => 'Tim Topmatch']);
        $different = User::factory()->create(['team_id' => $other->id, 'marketing_channel' => 'topmatch']);
        Livewire::test(AssistantContacts::class)->callAction('inputSatuan', data: [
            'company_name' => 'PT Asal', 'phone' => '081234567890', 'city' => 'Solo',
        ])->assertHasNoActionErrors();

        $this->actingAs($different);
        $this->travelTo(Carbon::parse('2026-04-07 23:59:59'));
        $form = ['company_name' => 'PT Topmatch', 'phone' => '+62 812-3456-7890'];
        Livewire::test(AssistantContacts::class)->callAction('inputSatuan', data: $form)->assertHasActionErrors(['phone']);
        $this->assertDatabaseCount('contacts', 1);

        $this->travelTo(Carbon::parse('2026-04-08 00:00:00'));
        Livewire::test(AssistantContacts::class)->callAction('inputSatuan', data: $form)->assertHasNoActionErrors();
        $this->assertDatabaseCount('contacts', 2);
        $this->assertDatabaseHas('contacts', ['input_by' => $assistant->id, 'marketing_channel' => 'toploker']);
        $this->assertDatabaseHas('contacts', ['input_by' => $different->id, 'marketing_channel' => 'topmatch', 'team_id' => $other->id]);
    }

    public function test_unexpected_audit_failure_rolls_back_batch_import_and_phone_reservations(): void
    {
        $this->assistant();
        $audit = $this->mock(SystemAuditService::class);
        $audit->shouldReceive('record')->twice()->andThrow(new RuntimeException('Simulated audit write failure'));

        $entries = "PT Satu,081234567890,Solo\nPT Dua,081234567891,Bekasi";
        $this->postJson(route('subleader.contacts.store'), ['entries' => $entries])->assertServerError();
        $this->assertDatabaseCount('contacts', 0);
        $this->assertDatabaseCount('contact_phone_reservations', 0);

        $this->post(route('subleader.contacts.import'), [
            'file' => UploadedFile::fake()->createWithContent('rollback.csv', "name,phone,city\n".$entries),
        ])->assertServerError();
        $this->assertDatabaseCount('contacts', 0);
        $this->assertDatabaseCount('contact_phone_reservations', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_archive_keeps_input_attribution_after_reassignment_channel_change_deactivation_and_deletion(): void
    {
        $this->travelTo(Carbon::parse('2026-04-15 09:00:00'));
        [$assistant, $first, $second] = $this->assistant();
        $originalName = $assistant->name;
        Livewire::test(AssistantContacts::class)->callAction('inputSatuan', data: [
            'company_name' => 'PT Atribusi', 'phone' => '081234567890', 'city' => 'Solo',
        ])->assertHasNoActionErrors();
        $this->travelTo(Carbon::parse('2026-05-01 08:00:00'));
        $this->artisan('contacts:archive-monthly')->assertSuccessful();
        $archive = ContactHistory::sole();
        $assertSnapshot = fn () => $this->assertDatabaseHas('contact_histories', [
            'id' => $archive->id, 'input_by' => $assistant->id, 'sub_leader_id' => $assistant->id,
            'team_id' => $first->id, 'marketing_channel' => 'toploker', 'original_created_at' => '2026-04-15 09:00:00',
        ]);

        $assistant->teams()->sync([$second->id]);
        $assistant->update(['marketing_channel' => 'topmatch', 'name' => 'Nama Setelah Perubahan']);
        $assertSnapshot();
        Livewire::test(AssistantArchive::class)->assertCanNotSeeTableRecords([$archive]);

        $assistant->teams()->attach($first);
        Livewire::test(AssistantArchive::class)->assertCanSeeTableRecords([$archive]);
        $assistant->update(['is_active' => false]);
        $this->get('/asisten-marketing/arsip')->assertForbidden();
        $assertSnapshot();
        $assistant->delete();
        $assertSnapshot();
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $assistant->id, 'actor_name' => $originalName, 'action' => 'assistant_contacts_input']);
    }

    private function assistant(?string $channel = null): array
    {
        $first = Team::create(['name' => 'Tim Pivot Pertama']);
        $second = Team::create(['name' => 'Tim Pivot Kedua']);
        $assistant = User::factory()->create(['team_id' => $second->id, 'marketing_channel' => $channel]);
        $assistant->teams()->attach([$first->id, $second->id]);
        $this->actingAs($assistant);
        Filament::setCurrentPanel(Filament::getPanel('asisten-marketing'));

        return [$assistant, $first, $second];
    }
}
