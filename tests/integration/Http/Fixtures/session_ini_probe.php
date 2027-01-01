<?php
declare(strict_types=1);

/**
 * Subprocess probe for SessionConfig ini-application fail-closed behavior
 * (M2 Task 1, fix round 2, Important 2).
 *
 * Why a separate probe instead of session_harness.php: the adverse trigger
 * (output before session configuration, which makes PHP refuse every
 * session ini_set() with "headers already sent") deliberately pollutes
 * stdout, so the result is written to a result FILE instead of stdout.
 *
 * Usage: php session_ini_probe.php <job-file.json> <repo-root>
 *
 * Job JSON keys:
 *   project_root  temp project root containing public/ and storage/
 *   config        full application config array (with a 'session' section)
 *   result_file   path the JSON result is written to
 *   early_output  when true, echo to stdout BEFORE apply() so the CLI SAPI
 *                 treats headers as sent and every session ini_set() fails
 *                 (same failure branch as a host-locked php.ini setting)
 *   helper        null, or {'key': ..., 'value': ...} to call
 *                 SessionConfig::applyIniSetting() directly in isolation
 *
 * Host-limitation note (recorded honestly in the test and the fix report):
 * PHP_INI_SYSTEM-locked php.ini settings cannot be simulated from userland
 * on this host; the early-output path exercises the identical ini_set()
 * failure branch (ini_set() returns false). The read-back MISMATCH branch
 * is not triggerable on PHP 8.6.1 CLI because ini_get() read-back is exact
 * for every required setting (verified by probe); the check is implemented
 * fail-closed and verified by code inspection plus the failure-branch tests.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

$jobFile = $argv[1] ?? '';
$repoRoot = $argv[2] ?? '';
$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job) || $repoRoot === '' || !isset($job['result_file'])) {
    fwrite(STDERR, "invalid probe invocation\n");
    exit(2);
}

require $repoRoot . '/src/autoload.php';

$result = [
    'threw' => null,
    'threw_at' => null,
    'session_status' => session_status(),
    'save_path' => null,
    'helper_effective' => null,
];

$projectRoot = (string)($job['project_root'] ?? '');

if (!empty($job['early_output'])) {
    // Adverse trigger: any stdout output makes the CLI SAPI treat headers as
    // sent, so every subsequent session ini_set() returns false (the same
    // branch a host-locked setting takes).
    echo "early output before session configuration\n";
}

try {
    if (isset($job['helper']) && is_array($job['helper'])) {
        $result['threw_at'] = 'helper';
        OpenWealth\Infrastructure\Session\SessionConfig::applyIniSetting(
            (string)$job['helper']['key'],
            (string)$job['helper']['value']
        );
        $result['threw_at'] = null;
        $result['helper_effective'] = ini_get((string)$job['helper']['key']);
    } else {
        try {
            $config = OpenWealth\Infrastructure\Session\SessionConfig::fromArray(
                $job['config'],
                $projectRoot,
                $projectRoot . '/public'
            );
        } catch (\Throwable $e) {
            $result['threw_at'] = 'fromArray';
            throw $e;
        }
        try {
            $config->apply();
        } catch (\Throwable $e) {
            $result['threw_at'] = 'apply';
            throw $e;
        }
        $result['session_status'] = session_status();
        $result['save_path'] = ini_get('session.save_path');
    }
} catch (\Throwable $e) {
    $result['threw'] = ['class' => get_class($e), 'message' => $e->getMessage()];
    $result['session_status'] = session_status();
}

// Never leave session state behind, whatever the outcome was.
if (session_status() === PHP_SESSION_ACTIVE) {
    $id = session_id();
    $path = ini_get('session.save_path');
    session_write_close();
    if (is_string($path) && $path !== '' && is_string($id) && $id !== '') {
        @unlink(rtrim($path, '/\\') . '/sess_' . $id);
    }
}

file_put_contents((string)$job['result_file'], (string)json_encode($result));
