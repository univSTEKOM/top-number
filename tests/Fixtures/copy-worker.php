<?php

use App\Models\User;
use App\Services\ContactCopyService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// A concurrent worker may ONLY open the temporary fixture created by the test.
$path = realpath($argv[1] ?? '');
$temp = realpath(dirname(__DIR__, 2).'/storage/framework/testing');
if (! $path || ! $temp || ! str_starts_with($path, $temp.DIRECTORY_SEPARATOR)
    || ! str_starts_with(basename($path), 'rekap-copy-') || ! str_ends_with($path, '.sqlite')) {
    fwrite(STDERR, 'Refusing a non-test database.');
    exit(2);
}
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$path);
putenv('DB_URL=');
putenv('APP_CONFIG_CACHE='.dirname(__DIR__, 2).'/bootstrap/cache/config.copy-worker.php');
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => $path,
    'database.connections.sqlite.busy_timeout' => 10000,
    'database.connections.sqlite.transaction_mode' => 'DEFERRED',
]);
DB::purge();
try {
    $user = User::findOrFail((int) $argv[2]);
    $service = new ContactCopyService;
    $batch = $service->prepare($user, $argv[4], [(int) $argv[3]]);
    $attemptId = Str::uuid()->toString();
    $service->startAttempt($user, $batch->id, $attemptId);
    $service->complete($user, $batch->id, now()->toIso8601String(), $attemptId);
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $e) {
    echo json_encode(['status' => $e->getStatusCode()]);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage());
    exit(1);
}
