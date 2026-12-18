<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChannelMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_legacy_conflicts_and_unassigned_ownership_without_changing_duplicate_trigger(): void
    {
        $migration = require database_path('migrations/2026_12_16_000001_create_contact_copy_records.php');
        $migration->down();
        $team = Team::create(['name' => 'Original team']);
        $actor = User::factory()->create(['role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => 'topmatch']);
        $contact = Contact::create([
            'phone' => '628123456789', 'normalized_phone' => '628123456789', 'team_id' => null,
            'period_key' => Contact::activePeriodKey(), 'is_contacted' => false,
        ]);
        foreach (['topmatch' => true, 'kerja_malam' => false] as $channel => $contacted) {
            DB::table('contact_channel_histories')->insert([
                'contact_id' => $contact->id, 'marketing_user_id' => $actor->id, 'marketing_channel' => $channel,
                'is_contacted' => $contacted, 'contacted_at' => $contacted ? now() : null,
                'status_updated_at' => now(), 'status_updated_by' => $actor->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $before = DB::table('contacts')->first();
        $migration->up();
        $after = DB::table('contacts')->first();
        foreach ((array) $before as $key => $value) {
            $this->assertEquals($value, $after->$key, 'Legacy column changed: '.$key);
        }
        $this->assertSame(2, MarketingActivity::count());
        $this->assertSame(1, MarketingActivity::where('is_contacted', true)->count());
        $this->assertSame(1, MarketingActivity::where('is_contacted', false)->count());
        $this->assertSame(2, MarketingActivity::whereNull('team_id')->count());
        $this->assertSame($team->id, $actor->fresh()->team_id);
        $this->assertSame('topmatch', $actor->fresh()->marketing_channel);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('contact_phone_rolling_duplicate');
        DB::table('contacts')->insert([
            'phone' => $contact->phone, 'normalized_phone' => $contact->normalized_phone,
            'marketing_channel' => 'kerja_malam', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
