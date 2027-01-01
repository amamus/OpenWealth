<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\Session;

use OpenWealth\Domain\Model\InputSnapshot;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Infrastructure\Input\JsonSnapshotCodec;

/**
 * Bounded canonical snapshot boundary shared by every working-state read/write.
 * Missing information is preservable input; structural errors are not.
 */
final class WorkingStateCodec
{
    public function __construct(
        private readonly InputSnapshotValidator $validator,
        private readonly JsonSnapshotCodec $codec,
    ) {
    }

    /** @return array{snapshot: InputSnapshot, json: string} */
    public function decode(string $json): array
    {
        if (strlen($json) > $this->codec->maxDecodeBytes()) {
            throw new WorkingStateException('snapshot_too_large');
        }

        try {
            $decoded = $this->codec->decode($json);
            $validation = $this->validator->validate($decoded);
        } catch (\Throwable) {
            throw new WorkingStateException('invalid_snapshot');
        }
        if (!$validation->isValid()) {
            // Aggregate isValid(), deliberately not isComplete(): unknown and
            // other provenanced missing information remains valid raw input.
            throw new WorkingStateException('invalid_snapshot');
        }

        try {
            $snapshot = InputSnapshot::fromArray($decoded);
            $canonical = $snapshot->toArray();
        } catch (\Throwable) {
            throw new WorkingStateException('invalid_snapshot');
        }
        if ($canonical !== $decoded) {
            throw new WorkingStateException('non_canonical_snapshot');
        }

        // Encoding is bounded by an encode -> bounded decode -> strict array
        // and byte comparison BEFORE any caller can commit the value.
        try {
            $canonicalJson = $this->codec->encode($canonical);
        } catch (\Throwable) {
            throw new WorkingStateException('non_canonical_snapshot');
        }
        if (strlen($canonicalJson) > $this->codec->maxDecodeBytes()) {
            throw new WorkingStateException('snapshot_too_large');
        }
        try {
            $roundTrip = $this->codec->decode($canonicalJson);
            $roundTripJson = $this->codec->encode($roundTrip);
        } catch (\Throwable) {
            throw new WorkingStateException('non_canonical_snapshot');
        }
        if ($roundTrip !== $canonical || $roundTripJson !== $canonicalJson || $canonicalJson !== $json) {
            throw new WorkingStateException('non_canonical_snapshot');
        }

        return ['snapshot' => $snapshot, 'json' => $canonicalJson];
    }
}
