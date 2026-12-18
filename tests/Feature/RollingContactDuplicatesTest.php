<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactImportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RollingContactDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private function row(): array
    {
        return [
            'phone' => '628123456789', 'normalized_phone' => '628123456789',
            'period_key' => Contact::activePeriodKey(), 'marketing_channel' => 'topmatch',
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    public function test_database_blocks_cross_channel_registration_across_week_and_month_boundaries(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 31)->setTime(10, 0));
        DB::table('contacts')->insert($this->row());
        $this->travel(2)->days();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('contact_phone_rolling_duplicate');
        DB::table('contacts')->insert(array_replace($this->row(), ['marketing_channel' => 'toploker']));
    }

    public function test_seventh_calendar_day_allows_registration_before_original_input_time(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
        Contact::create($this->row());
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(23, 59, 59));
        $this->assertTrue(Contact::query()->recentlyRegistered()->exists());
        $this->assertSame(0, Contact::bulkInsertIgnoringDuplicates([$this->row()]));
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(0, 0));
        $this->assertFalse(Contact::query()->recentlyRegistered()->exists());
        $this->assertSame(1, Contact::bulkInsertIgnoringDuplicates([$this->row()]));
        $this->travelTo(now()->setTime(7, 0));
        $this->assertSame(0, Contact::bulkInsertIgnoringDuplicates([$this->row()]));
    }

    public function test_monday_seven_am_is_allowed_after_previous_monday_ten_am(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
        Contact::create($this->row());
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(7, 0));
        $this->assertFalse(Contact::query()->recentlyRegistered()->exists());
        $this->assertSame(1, Contact::bulkInsertIgnoringDuplicates([$this->row()]));
    }

    public function test_import_cannot_reset_reservation_after_contact_is_archived_or_deleted(): void
    {
        $user = User::factory()->create();
        Contact::create($this->row());
        Contact::query()->delete();
        $summary = app(ContactImportService::class)->importRows([
            ['phone' => '+62 812-3456-789', 'contact_name' => 'Company'],
        ], ['input_by' => $user->id, 'marketing_channel' => 'topmatch', 'team_id' => Team::create(['name' => 'Import'])->id]);
        $this->assertSame(0, $summary['created']);
        $this->assertSame(1, $summary['skipped_duplicate']);
    }
}
