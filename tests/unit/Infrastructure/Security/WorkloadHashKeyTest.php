<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\Security;

use OpenWealth\Infrastructure\Security\WorkloadHashKey;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Workload HMAC key encoding contract (M2 Task 1, fix round 2,
 * Important 7 / ADR-0012).
 *
 * CONTRACT RULING (standing owner instruction: "do not ask again, go
 * allways with your recommanded option"): production keys are exactly 64
 * lowercase hex characters — the encoding of 32 bytes generated with
 * random_bytes(32) — and operators MUST generate them with the CSPRNG
 * generator (bin/generate-workload-key or WorkloadHashKey::generate()).
 *
 * HONESTY RULE: validation here is FORMAT/LENGTH validation only. Entropy
 * CANNOT be proven from the encoded string — formatting alone does not
 * prove entropy for every possible string (a 64-character repeated string
 * satisfies the format). The entropy guarantee comes from the CSPRNG
 * generation procedure, which is why the generator is provided, tested
 * here, and mandated by the documentation. No test or document may claim
 * "verified entropy".
 */
final class WorkloadHashKeyTest extends TestCase
{
    public function testGeneratedKeysSatisfyTheEncodingContract(): void
    {
        $key = WorkloadHashKey::generate();
        $this->assertSame(64, strlen($key), 'a generated key must be exactly 64 characters');
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', $key), 'a generated key must be 64 lowercase hex characters');
        $this->assertTrue(WorkloadHashKey::isProductionFormat($key), 'a generated key must satisfy the production format');

        // CSPRNG output: two generated keys differ (no constant/degenerate output).
        $other = WorkloadHashKey::generate();
        $this->assertTrue($key !== $other, 'two CSPRNG-generated keys must differ');
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', $other));
    }

    public function testFormatValidationAcceptsOnlyExact64LowercaseHex(): void
    {
        // Valid: 64 lowercase hex (format check only — see the honesty rule
        // in the class docblock: this is NOT entropy verification).
        $this->assertTrue(WorkloadHashKey::isProductionFormat(bin2hex(random_bytes(32))));
        $this->assertTrue(WorkloadHashKey::isProductionFormat(str_repeat('0123456789abcdef', 4)));

        // The controller's repeated-a probe (32 characters) is rejected
        // under the encoding contract (re-review round 2, Important 7).
        $this->assertFalse(WorkloadHashKey::isProductionFormat(str_repeat('a', 32)), 'the 32-character repeated-a probe must be rejected');

        // Malformed encodings are rejected: wrong length, uppercase, non-hex.
        $this->assertFalse(WorkloadHashKey::isProductionFormat(''));
        $this->assertFalse(WorkloadHashKey::isProductionFormat('short'));
        $this->assertFalse(WorkloadHashKey::isProductionFormat(str_repeat('a', 63)), '63 characters must be rejected');
        $this->assertFalse(WorkloadHashKey::isProductionFormat(str_repeat('a', 65)), '65 characters must be rejected');
        $this->assertFalse(WorkloadHashKey::isProductionFormat(str_repeat('A', 64)), 'uppercase hex must be rejected (strict lowercase encoding)');
        $this->assertFalse(WorkloadHashKey::isProductionFormat(str_repeat('g', 64)), 'non-hex characters must be rejected');
        $this->assertFalse(WorkloadHashKey::isProductionFormat('test-key-' . bin2hex(random_bytes(16))), 'prefixed keys must be rejected');
    }

    public function testDevelopmentKeyIsClearlyLabeledAndDistinct(): void
    {
        $this->assertTrue(str_contains(WorkloadHashKey::DEVELOPMENT_KEY, 'DEV-ONLY-NOT-FOR-PRODUCTION'), 'the development key must be clearly labeled non-production');
        $this->assertFalse(WorkloadHashKey::isProductionFormat(WorkloadHashKey::DEVELOPMENT_KEY), 'the labeled development key is not a production-format key');
        $this->assertTrue(WorkloadHashKey::isLabeledDevelopmentKey(WorkloadHashKey::DEVELOPMENT_KEY));
        $this->assertFalse(WorkloadHashKey::isLabeledDevelopmentKey(bin2hex(random_bytes(32))));
        // Known-public key material is listed for refusal.
        $this->assertTrue(in_array(WorkloadHashKey::DEVELOPMENT_KEY, WorkloadHashKey::REFUSED_PUBLIC_KEYS, true));
        $this->assertTrue(in_array('openwealth-dev-only-workload-hash-key', WorkloadHashKey::REFUSED_PUBLIC_KEYS, true), 'the previously committed public fallback key must stay refused');
    }

    public function testGenerationCommandOutputsAContractKey(): void
    {
        $root = dirname(__DIR__, 4);
        $command = [PHP_BINARY, $root . '/bin/generate-workload-key'];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertTrue(is_resource($process), 'could not start the generation command');
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $this->assertSame(0, $exit, 'the generation command must exit 0; stderr: ' . $stderr);
        $this->assertSame('', trim($stderr), 'the generation command must not emit warnings');
        $key = trim($stdout);
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', $key), 'the command must output exactly one 64-lowercase-hex key: ' . $stdout);
        $this->assertTrue(WorkloadHashKey::isProductionFormat($key), 'the command output must satisfy the production format');
    }
}
