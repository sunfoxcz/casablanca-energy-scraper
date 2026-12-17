<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\DTO;

use DateTimeImmutable;

final readonly class PowerReading
{
    public function __construct(
        public DateTimeImmutable $timestamp,
        /** Null when the portal has no measurement at this timestamp. */
        public ?float $powerKw,
    ) {}
}
