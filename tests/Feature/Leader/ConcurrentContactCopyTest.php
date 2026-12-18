<?php

namespace Tests\Feature\Leader;

use App\Models\Contact;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

class ConcurrentContactCopyTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_independent_processes_cannot_both_copy_the_same_team_phone(): void
    {
        $team = Team::create(['name' => 'Concurrent fixture']);
        $users = collect(['toploker', 'topmatch'])->map(fn ($channel) => User::factory()->create([
            'role' => 'leader', 'team_id' => $team->id, 'marketing_channel' => $channel,
        ]));
        $contact = Contact::create([
            'phone' => '628123456789', 'normalized_phone' => '628123456789',
            'team_id' => $team->id, 'period_key' => Contact::activePeriodKey(),
        ]);
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        $file = $directory.'/rekap-copy-'.Str::uuid().'.sqlite';
        touch($file);
        $fixture = new PDO('sqlite:'.$file);
        try {
            // Clone only the isolated :memory: test schema/data, never the configured app DB.
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));
            $tables = DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
            foreach ($tables as $table) {
                $fixture->exec($table->sql);
                foreach (DB::table($table->name)->get() as $row) {
                    $values = array_values((array) $row);
                    $statement = $fixture->prepare('INSERT INTO "'.$table->name.'" VALUES ('.implode(',', array_fill(0, count($values), '?')).')');
                    $statement->execute($values);
                }
            }
            foreach (DB::select("SELECT sql FROM sqlite_master WHERE type IN ('index', 'trigger') AND sql IS NOT NULL") as $entry) {
                $fixture->exec($entry->sql);
            }
            $workers = [];
            foreach ($users as $user) {
                $pipes = [];
                $process = proc_open([PHP_BINARY, base_path('tests/Fixtures/copy-worker.php'), $file, (string) $user->id, (string) $contact->id, (string) Str::uuid()], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($process);
                fclose($pipes[0]);
                $workers[] = [$process, $pipes];
            }
            $statuses = [];
            $workerErrors = [];
            foreach ($workers as [$process, $pipes]) {
                $output = stream_get_contents($pipes[1]);
                $errors = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $workerErrors[] = [proc_close($process), $errors];
                $statuses[] = json_decode($output, true)['status'] ?? 500;
            }
            foreach ($workerErrors as [$code, $error]) {
                $this->assertSame(0, $code, $error);
            }
            sort($statuses);
            $this->assertSame([200, 409], $statuses);
            $this->assertSame(1, (int) $fixture->query("SELECT COUNT(*) FROM marketing_activities WHERE source = 'clipboard_copy'")->fetchColumn());
            $this->assertSame(1, (int) $fixture->query('SELECT COUNT(*) FROM team_contact_claims WHERE completed_at IS NOT NULL')->fetchColumn());
        } finally {
            unset($statement);
            $fixture = null;
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
