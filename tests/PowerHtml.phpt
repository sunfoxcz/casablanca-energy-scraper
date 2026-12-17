<?php

declare(strict_types=1);

use Sunfox\CasablancaEnergyScraper\Parser\PowerChartParser;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$html = str_replace(
    '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>',
    '',
    fixture('watts'),
);
$previous = libxml_use_internal_errors(false);
try {
    $chart = PowerChartParser::parse($html);
    Assert::false(libxml_use_internal_errors());
    Assert::same('HC1, řada 2, stojan 3, sekce A', $chart->locations[0]['name']);

    libxml_use_internal_errors(true);
    new DOMDocument()->loadXML('<invalid>');
    $errors = libxml_get_errors();
    PowerChartParser::parse($html);
    Assert::true(libxml_use_internal_errors());
    Assert::equal($errors, libxml_get_errors());
} finally {
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
}
