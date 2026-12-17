<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\DTO;

final readonly class EnergyConsumption
{
    public function __construct(
        public int $year,
        public int $month,
        public float $totalConsumptionKwh,
        public float $overLimitKwh,
    ) {
    }
}
