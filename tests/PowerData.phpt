<?php

declare(strict_types=1);

use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\DailyPowerParser;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$html = <<<'HTML'
    <canvas id="measurements-server_power_chart-power" data-labels='["16.12. 23:50","","",""]'
        data-data1="[null,0,null,0.12]" data-data1label="Příkon (kW)"></canvas>
    HTML;
$chart = DailyPowerParser::parse($html);
Assert::same(2, $chart['missingSampleCount']);
Assert::same(0.0, $chart['readings'][0]->powerKw);
Assert::same(0.12, $chart['readings'][1]->powerKw);
Assert::same('17.12. 00:05', $chart['readings'][1]->timestamp->format('d.m. H:i'));

foreach ([
    '',
    '[',
    '[]',
    '{}',
    'true',
    '1',
    '[3]',
    '[null,null,null,null]',
    '[0,true,1,1]',
    '[0,1e999,1,1]',
    '[0,{},1,1]',
] as $invalid) {
    $broken = str_replace('[null,0,null,0.12]', $invalid, $html);
    Assert::exception(fn() => DailyPowerParser::parse($broken), ScraperException::class);
}

foreach ([
    '<html></html>',
    str_replace('(kW)', '(MW)', $html),
    str_replace('(kW)', '', $html),
    str_replace('16.12. 23:50', '', $html),
    str_replace('""', '123', $html),
    str_replace('data-labels', 'invalid', $html),
] as $broken) {
    Assert::exception(fn() => DailyPowerParser::parse($broken), ScraperException::class);
}
