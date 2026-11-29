<?php

namespace Base\Company\Model;

/**
 * What company:deadlines:sync did: the computed deadlines added, updated
 * (a title, a date, a detail the register changed), removed (an obligation
 * gone from the answer, neither done nor past) and left as they were - or,
 * $skipped, why nothing was computed (nothing is then removed).
 */
final readonly class SyncReport
{
    public function __construct(
        public int $added = 0,
        public int $updated = 0,
        public int $removed = 0,
        public int $unchanged = 0,
        public ?string $skipped = null,
    ) {
    }

    public function isSkipped(): bool
    {
        return null !== $this->skipped;
    }
}
