<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_import_contacts_into_selected_team(): void
    {
        $team = Team::create(['name' => 'Tim Superadmin']);
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPERADMIN,
        ]);

        Contact::create([
            'contact_name' => 'Existing',
            'phone' => '628111111001',
            'normalized_phone' => '628111111001',
            'period_key' => Contact::activePeriodKey(),
            'dedup_week' => Contact::activeDedupWeekKey(),
            'team_id' => $team->id,
            'sub_leader_id' => null,
            'input_by' => $superAdmin->id,
            'leader_id' => null,
        ]);

        $csv = implode("\n", [
            'nama_perusahaan,phone,kota',
            'PT Budi,628111111002,bekasi',
            'PT Siti,628111111001,Solo',
            'PT Invalid,ABCDEF,Solo',
            'PT Rani,628111111003,Semarang',
            'PT Duplikat,628111111003,Semarang',
            'PT Provinsi,628111111004,Jawa Tengah',
            ',628111111005,Solo',
            'PT TanpaKota,628111111006,',
        ]);

        $file = UploadedFile::fake()->createWithContent('contacts.csv', $csv);

        $response = $this->actingAs($superAdmin)
            ->post(route('superadmin.import.store'), [
                'team_id' => $team->id,
                'file' => $file,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Import selesai. Berhasil: 2, Duplikat: 2, Tidak valid / data tidak lengkap: 4.');

        $contacts = Contact::query()->where('team_id', $team->id)->get();

        $this->assertCount(3, $contacts);
        $this->assertSame($team->id, $contacts->first()->team_id);
        $this->assertSame($superAdmin->id, $contacts->first()->input_by);
        $this->assertSame('628111111002', $contacts->where('normalized_phone', '628111111002')->first()->normalized_phone);
        $this->assertDatabaseHas('contacts', [
            'contact_name' => 'PT Budi',
            'city' => 'Bekasi',
            'normalized_phone' => '628111111002',
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'team_id' => $team->id,
            'input_by' => $superAdmin->id,
        ]);
    }

    public function test_superadmin_import_skips_rows_without_required_columns(): void
    {
        $team = Team::create(['name' => 'Tim Superadmin']);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);

        foreach (["phone\n628111111002", "name,phone\nPT Budi,628111111002", "phone,city\n628111111002,Bekasi"] as $csv) {
            $response = $this->actingAs($superAdmin)
                ->post(route('superadmin.import.store'), [
                    'team_id' => $team->id,
                    'file' => UploadedFile::fake()->createWithContent('contacts.csv', $csv),
                ]);

            $response->assertRedirect();
            $response->assertSessionHas('success', 'Import selesai. Berhasil: 0, Duplikat: 0, Tidak valid / data tidak lengkap: 1.');
            $this->assertDatabaseCount('contacts', 0);
        }
    }

    public function test_superadmin_import_requires_team_selection(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPERADMIN,
        ]);

        $file = UploadedFile::fake()->createWithContent('contacts.csv', "name,phone\nBudi,628111111002");

        $response = $this->actingAs($superAdmin)
            ->post(route('superadmin.import.store'), [
                'file' => $file,
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('team_id');
        $this->assertSame(0, Contact::count());
    }
}
