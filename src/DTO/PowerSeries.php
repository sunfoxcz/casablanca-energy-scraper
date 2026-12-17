<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\DTO;

/** The rolling graph for one distribution point, in chronological order. */
final readonly class PowerSeries
{
    /** @param non-empty-list<PowerReading> $readings */
    public function __construct(
        public string $locationCode,
        public string $locationName,
        public array $readings,
    ) {}
}
