<?php
declare(strict_types=1);

/**
 * Subprocess harness for WorkloadLimitTest::testParallelCounterUpdatesAreAtomicAndBounded.
 *
 * Atomicity of the shared counter store can only be proven across real
 * parallel processes, so this script constructs the actual
 * WorkloadCounterStore and consumes counters in a loop. It is test
 * infrastructure: not a *Test.php file, never discovered by the runner.
 *
 * Usage: php workload_harness.php <job-file.json> <repo-root>
 *
 * Job JSON keys: storage_path, window_seconds, client_limit, global_limit,
 * max_client_buckets, client_key (64 hex chars), now, consumes, sleep_micros.
 * Output: single JSON object on stdout.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '') {
    fwrite(STDERR, "invalid harness invocation\n");
    exit(2);
}

require $repoRoot . '/src/autoload.php';

$out = ['allowed' => 0, 'rejected' => 0, 'capacity' => 0, 'threw' => null];

$required = [
    'OpenWealth\\Infrastructure\\Security\\WorkloadCounterStore',
    'OpenWealth\\Infrastructure\\Security\\WorkloadDecision',
];
$missing = [];
foreach ($required as $class) {
    if (!class_exists($class)) {
        $missing[] = $class;
    }
}
if ($missing !== []) {
    $out['threw'] = ['class' => 'MissingClass', 'message' => 'Missing: ' . implode(', ', $missing)];
    echo json_encode($out);
    exit(0);
}

try {
    $store = new OpenWealth\Infrastructure\Security\WorkloadCounterStore(
        (string)$job['storage_path'],
        (int)$job['window_seconds'],
        (int)$job['client_limit'],
        (int)$job['global_limit'],
        (int)$job['max_client_buckets']
    );
    $now = (int)$job['now'];
    $consumes = (int)$job['consumes'];
    $sleepMicros = (int)($job['sleep_micros'] ?? 0);
    for ($i = 0; $i < $consumes; $i++) {
        $decision = $store->consume((string)$job['client_key'], $now);
        if ($decision->capacityExceeded()) {
            $out['capacity']++;
        } elseif ($decision->allowed()) {
            $out['allowed']++;
        } else {
            $out['rejected']++;
        }
        if ($sleepMicros > 0) {
            usleep($sleepMicros);
        }
    }
} catch (\Throwable $e) {
    $out['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
}

echo json_encode($out);
