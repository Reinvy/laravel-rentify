<?php

// Integration check against a dedicated SQLite file, with two independent PHP processes.
use App\Rental\Reservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';

if (! isset($argv[1])) {
    $file = tempnam(sys_get_temp_dir(), 'rentify-db-');
    $env = ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file, 'DB_URL' => '', 'APP_ENV' => 'testing', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'APP_CONFIG_CACHE' => $file.'.config'];
    try {
        (new Process([PHP_BINARY, 'artisan', 'migrate', '--force'], dirname(__DIR__), $env))->mustRun();
        (new Process([PHP_BINARY, 'artisan', 'db:seed', '--class=RentalDemoSeeder', '--force'], dirname(__DIR__), $env))->mustRun();
        $workers = [];
        foreach (['a', 'b'] as $key) {
            $worker = new Process([PHP_BINARY, __FILE__, $key], dirname(__DIR__), $env);
            $worker->start();
            $workers[] = $worker;
        }
        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            if (! $worker->isSuccessful()) {
                throw new RuntimeException($worker->getErrorOutput().$worker->getOutput());
            }
            $results[] = trim($worker->getOutput());
        }
        sort($results);
        if ($results !== ['booked', 'unavailable']) {
            throw new RuntimeException(json_encode($results));
        }
        echo "OK: one reservation, one refusal\n";
    } finally {
        foreach ([$file, $file.'.a', $file.'.b'] as $tmp) {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }
    exit;
}

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$bookings = new Reservations;
$branch = DB::table('branches')->first();
$data = ['units' => [1], 'method' => 'pickup', 'start' => now()->addDays(3)->toDateString(), 'end' => now()->addDays(5)->toDateString(), 'phone' => '08123456789', 'customer' => 'Concurrent'];
$quote = $bookings->quote($branch, $data);
$file = getenv('DB_DATABASE');
touch($file.'.'.$argv[1]);
$limit = time() + 10;
while (! is_file($file.'.a') || ! is_file($file.'.b')) {
    if (time() > $limit) {
        throw new RuntimeException('Barrier timeout');
    }
    usleep(5000);
}
try {
    $bookings->reserve($branch->id, $data, $quote, (string) Str::uuid());
    echo 'booked';
} catch (ValidationException $e) {
    if (! str_contains($e->getMessage(), 'tidak tersedia')) {
        throw $e;
    }
    echo 'unavailable';
}
