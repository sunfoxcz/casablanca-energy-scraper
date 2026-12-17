<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\DTO;

final readonly class LocationEnergyConsumption
{
    public function __construct(
        public int $year,
        public int $month,
        public string $locationName,
        public ?string $locationCode,
        public float $totalConsumptionKwh,
        public float $overLimitKwh,
    ) {
    }
}
