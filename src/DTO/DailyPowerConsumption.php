<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\DTO;

use DateTimeImmutable;

final readonly class DailyPowerConsumption
{
    /**
     * @param array<PowerReading> $readings Individual 5-minute power readings
     */
    public function __construct(
        public string $locationCode,
        public string $locationName,
        public DateTimeImmutable $date,
        public array $readings,
        public float $totalKwh,
        public float $averageKw,
        public float $peakKw,
    ) {
    }
}
