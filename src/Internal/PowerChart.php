<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Internal;

use Sunfox\CasablancaIsScraper\DTO\PowerReading;

/** @internal */
final readonly class PowerChart
{
    /**
     * @param list<array{code: string, name: string}> $locations
     * @param non-empty-list<PowerReading> $readings
     */
    public function __construct(
        public array $locations,
        public string $currentLocation,
        public array $readings,
        public int $missingSampleCount,
    ) {}
}
