<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\Session;

use OpenWealth\Infrastructure\Session\WorkingStateException;
use OpenWealth\Infrastructure\Session\WorkingStateRevision;
use OpenWealth\Tests\Framework\TestCase;

final class WorkingStateRevisionTest extends TestCase
{
    public function testCheckedIncrementAndExactTransportBoundary(): void
    {
        $this->assertSame(9007199254740991, WorkingStateRevision::MAX, 'JavaScript exact-integer cap');
        $this->assertSame(1, WorkingStateRevision::increment(0), 'first mutation increments once');
        $this->assertSame(2, WorkingStateRevision::increment(1), 'second mutation increments once');
        $this->assertSame(
            9007199254740991,
            WorkingStateRevision::increment(9007199254740990),
            'last exact transport revision is reachable'
        );
        $this->assertSame(9007199254740991, WorkingStateRevision::assertRevision(9007199254740991));
        $this->assertSame(0, WorkingStateRevision::assertClientSequence(0));
        $this->assertSame(9007199254740991, WorkingStateRevision::assertClientSequence(9007199254740991));
        $this->assertRejected(
            static fn (): mixed => WorkingStateRevision::increment(9007199254740991),
            'revision_overflow'
        );
    }

    public function testInvalidRevisionsAndClientSequencesFailClosed(): void
    {
        foreach ([-1, 9007199254740992, 1.0, '1', true, null, []] as $invalid) {
            $this->assertRejected(
                static fn (): mixed => WorkingStateRevision::assertRevision($invalid),
                'invalid_revision'
            );
            $this->assertRejected(
                static fn (): mixed => WorkingStateRevision::assertClientSequence($invalid),
                'invalid_client_sequence'
            );
        }
    }

    public function testFreshnessRequiresRevisionAndClientSequenceEquality(): void
    {
        $this->assertTrue(WorkingStateRevision::isFresh(2, 7, 2, 7), 'exact latest pair is fresh');
        $this->assertTrue(WorkingStateRevision::isFresh(2, 7, 2, 7), 'predicate is pure and repeatable');
        $this->assertFalse(WorkingStateRevision::isFresh(1, 7, 2, 7), 'older revision is stale');
        $this->assertFalse(WorkingStateRevision::isFresh(2, 6, 2, 7), 'older client sequence is stale');
        $this->assertFalse(WorkingStateRevision::isFresh(2, 7, 3, 7), 'revision mismatch is stale');
        $this->assertFalse(WorkingStateRevision::isFresh(2, 8, 2, 7), 'sequence mismatch is stale even when newer');
        $this->assertFalse(WorkingStateRevision::isFresh(3, 7, 2, 7), 'candidate-newer is not proof of latest-known equality');
    }

    public function testFreshnessRejectsInvalidCandidateAndLatestKnownPairs(): void
    {
        $this->assertRejected(
            static fn (): mixed => WorkingStateRevision::isFresh(1, -1, 1, 0),
            'invalid_client_sequence'
        );
        $this->assertRejected(
            static fn (): mixed => WorkingStateRevision::isFresh(1, 0, 1, 9007199254740992),
            'invalid_client_sequence'
        );
        $this->assertRejected(
            static fn (): mixed => WorkingStateRevision::isFresh(-1, 0, 1, 0),
            'invalid_revision'
        );
        $this->assertRejected(
            static fn (): mixed => WorkingStateRevision::isFresh(1, 0, '1', 0),
            'invalid_revision'
        );
    }

    private function assertRejected(callable $operation, string $expectedReason): void
    {
        try {
            $operation();
        } catch (WorkingStateException $error) {
            $this->assertSame($expectedReason, $error->reason(), 'fixed-safe arithmetic rejection');
            $this->assertSame('REJECTED', $error->outcome(), 'arithmetic rejection outcome');
            return;
        } catch (\Throwable) {
            $this->fail('wrong exception category for revision/sequence rejection');
            return;
        }
        $this->fail('expected revision/sequence rejection was not thrown');
    }
}
