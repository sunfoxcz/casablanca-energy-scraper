<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\DTO;

use DateTimeImmutable;

final readonly class PowerReading
{
    public function __construct(
        public DateTimeImmutable $timestamp,
        public float $powerKw,
    ) {
    }
}
