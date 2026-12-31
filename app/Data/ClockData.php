<?php

namespace App\Data;

/**
 * What the browser sends when an employee taps the clock button. The time is never taken from here.
 */
final readonly class ClockData
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public string $selfiePath,
        public ?string $reason = null,
    ) {}

    /**
     * The reason with surrounding whitespace removed, or null when nothing was written.
     */
    public function trimmedReason(): ?string
    {
        $reason = trim((string) $this->reason);

        return $reason === '' ? null : $reason;
    }
}
