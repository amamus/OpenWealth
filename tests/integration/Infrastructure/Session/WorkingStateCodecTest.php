<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Integration\Infrastructure\Session;

use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Domain\Model\InputSnapshot;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Infrastructure\Input\JsonSnapshotCodec;
use OpenWealth\Infrastructure\Session\WorkingStateCodec;
use OpenWealth\Infrastructure\Session\WorkingStateException;
use OpenWealth\Tests\Framework\CanonicalSnapshotFixtures;
use OpenWealth\Tests\Framework\TestCase;

final class WorkingStateCodecTest extends TestCase
{
    public function testCompleteCanonicalRoundTripPreservesFloatsAndProvenance(): void
    {
        $jsonCodec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $json = $jsonCodec->encode($data);
        $validation = $this->validator()->validate($data);
        $this->assertTrue($validation->isValid() && $validation->isComplete(), 'fixture must be complete and valid');

        $result = $this->boundary($jsonCodec)->decode($json);

        $this->assertTrue($result['snapshot'] instanceof InputSnapshot, 'restored snapshot type');
        $this->assertTrue($result['snapshot']->toArray() === $data, 'canonical array must round-trip exactly');
        $this->assertTrue($result['json'] === $json, 'canonical bytes must round-trip exactly');
        $this->assertTrue(is_float($data['household']['housing']['expectedRentalGrowth']['value']), 'fixture float type');
        $this->assertTrue(is_float($result['snapshot']->toArray()['household']['housing']['expectedRentalGrowth']['value']), 'zero-float type preservation');
        $this->assertTrue(is_float($result['snapshot']->toArray()['properties'][0]['landAreaSquareMetres']['value']), 'integral-float type preservation');
        $this->assertTrue($result['snapshot']->toArray()['household']['incomeSources'][0]['monthlyAmountCents']['provenance'] === 'estimated', 'provenance preservation');
    }

    public function testValidIncompleteUnknownInputSurvivesWithoutZeroSubstitution(): void
    {
        $jsonCodec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $data['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => null,
            'provenance' => 'unknown',
        ];
        $validation = $this->validator()->validate($data);
        $this->assertTrue($validation->isValid(), 'missing information is not a structural error');
        $this->assertFalse($validation->isComplete(), 'fixture must be genuinely incomplete');
        $this->assertTrue($validation->hasMissingInformation(), 'fixture must contain missing information');
        $json = $jsonCodec->encode($data);

        $result = $this->boundary($jsonCodec)->decode($json);
        $restored = $result['snapshot']->toArray();

        $this->assertTrue($restored === $data, 'valid-incomplete canonical array preservation');
        $this->assertTrue($result['json'] === $json, 'valid-incomplete canonical byte preservation');
        $this->assertTrue($restored['household']['incomeSources'][0]['monthlyAmountCents']['value'] === null, 'unknown must remain null');
        $this->assertTrue($restored['household']['incomeSources'][0]['monthlyAmountCents']['provenance'] === 'unknown', 'unknown provenance must remain unknown');
        $this->assertTrue($restored['household']['incomeSources'][0]['monthlyAmountCents']['value'] !== 0, 'unknown must never become zero');
    }

    public function testStructuralErrorsAndUnknownKeysFailClosedWithoutPayloadDisclosure(): void
    {
        $jsonCodec = new JsonSnapshotCodec();
        $unknownRoot = CanonicalSnapshotFixtures::validData();
        $unknownRoot['private-marker'] = true;
        $unknownNested = CanonicalSnapshotFixtures::validData();
        $unknownNested['household']['private-marker'] = true;
        $wrongType = CanonicalSnapshotFixtures::validData();
        $wrongType['household']['memberCount']['value'] = '2';

        foreach ([$unknownRoot, $unknownNested, $wrongType] as $data) {
            $json = $jsonCodec->encode($data);
            $this->assertRejected(
                fn (): mixed => $this->boundary($jsonCodec)->decode($json),
                'invalid_snapshot'
            );
        }
        $this->assertRejected(
            fn (): mixed => $this->boundary($jsonCodec)->decode('{"private-marker":}'),
            'invalid_snapshot'
        );
    }

    public function testCodecAcceptedButNonCanonicalBytesFailClosed(): void
    {
        $jsonCodec = new JsonSnapshotCodec();
        $data = CanonicalSnapshotFixtures::validData();
        $json = $jsonCodec->encode($data);
        $reordered = $jsonCodec->encode(array_reverse($data, true));
        $integralFloat = str_replace(
            '"recognitionFactor":{"value":1.0',
            '"recognitionFactor":{"value":1',
            $json,
            $replacements
        );
        $this->assertSame(2, $replacements, 'float fixture replacement count');

        foreach ([' ' . $json, $json . "\n", $reordered, $integralFloat] as $candidate) {
            $this->assertRejected(
                fn (): mixed => $this->boundary($jsonCodec)->decode($candidate),
                'non_canonical_snapshot'
            );
        }
    }

    public function testInjectedDecodeBoundAlsoBoundsEncodeBeforeCommit(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $defaultCodec = new JsonSnapshotCodec();
        $json = $defaultCodec->encode($data);
        $length = strlen($json);
        $this->assertTrue($length > 1024, 'fixture must exceed the small test bound');
        $this->assertSame(65536, $defaultCodec->maxDecodeBytes(), 'default decode byte bound');

        $exactCodec = new JsonSnapshotCodec(maxDecodeBytes: $length);
        $this->assertSame($length, $exactCodec->maxDecodeBytes(), 'custom decode byte bound');
        $exact = $this->boundary($exactCodec)->decode($json);
        $this->assertTrue($exact['json'] === $json, 'exact-bound canonical input must pass');

        $smallCodec = new JsonSnapshotCodec(maxDecodeBytes: 1024);
        $this->assertRejected(
            fn (): mixed => $this->boundary($smallCodec)->decode($json),
            'snapshot_too_large'
        );
        $tooSmallCodec = new JsonSnapshotCodec(maxDecodeBytes: $length - 1);
        $this->assertRejected(
            fn (): mixed => $this->boundary($tooSmallCodec)->decode($json),
            'snapshot_too_large'
        );
    }

    private function boundary(JsonSnapshotCodec $codec): WorkingStateCodec
    {
        return new WorkingStateCodec($this->validator(), $codec);
    }

    private function validator(): InputSnapshotValidator
    {
        return new InputSnapshotValidator(
            new InputLimits(),
            new AcquisitionDerivation(new AcquisitionCostCalculator())
        );
    }

    private function assertRejected(callable $operation, string $expectedReason): void
    {
        try {
            $operation();
        } catch (WorkingStateException $error) {
            $this->assertSame($expectedReason, $error->reason(), 'fixed-safe rejection reason');
            $this->assertSame('REJECTED', $error->outcome(), 'validation rejection outcome');
            $this->assertFalse(str_contains($error->getMessage(), 'private-marker'), 'raw payload must not appear in exceptions');
            return;
        } catch (\Throwable) {
            $this->fail('wrong exception category for canonical rejection');
            return;
        }
        $this->fail('expected canonical rejection was not thrown');
    }
}
