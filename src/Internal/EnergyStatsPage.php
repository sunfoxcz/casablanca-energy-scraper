<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Internal;

use Sunfox\CasablancaEnergyScraper\DTO\EnergyConsumption;

/** @internal */
final readonly class EnergyStatsPage
{
    /** @param list<EnergyConsumption> $months */
    public function __construct(
        public array $months,
        public int $highestLinkedPage,
    ) {}
}
