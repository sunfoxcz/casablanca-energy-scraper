<?php

declare(strict_types=1);

use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;
use Sunfox\CasablancaEnergyScraper\Parser\PowerChartParser;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$html = <<<'HTML'
    <canvas id="measurements-server_power_chart-power" data-labels='["16.12. 23:50","","",""]'
        data-data1="[null,0,null,0.12]" data-data1label="Příkon (kW)"></canvas>
    HTML;
$chart = PowerChartParser::parse($html);
Assert::same([null, 0.0, null, 0.12], array_column($chart->readings, 'powerKw'));
Assert::same('17.12. 00:00', $chart->readings[2]->timestamp->format('d.m. H:i'));
Assert::same('17.12. 00:05', $chart->readings[3]->timestamp->format('d.m. H:i'));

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
    Assert::exception(fn() => PowerChartParser::parse($broken), ScraperException::class);
}

foreach ([
    '<html></html>',
    str_replace('(kW)', '(MW)', $html),
    str_replace('(kW)', '', $html),
    str_replace('16.12. 23:50', '', $html),
    str_replace('""', '123', $html),
    str_replace('data-labels', 'invalid', $html),
] as $broken) {
    Assert::exception(fn() => PowerChartParser::parse($broken), ScraperException::class);
}
