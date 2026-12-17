<?php

declare(strict_types=1);

use Sunfox\CasablancaEnergyScraper\Parser\HtmlDocument;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$previous = libxml_use_internal_errors(false);
try {
    $html = '<canvas>Odběrné místo</canvas>';
    Assert::same('Odběrné místo', HtmlDocument::xpath($html)->evaluate('string(//canvas)'));
    Assert::false(libxml_use_internal_errors());

    libxml_use_internal_errors(true);
    new DOMDocument()->loadXML('<broken>');
    $errors = libxml_get_errors();
    HtmlDocument::xpath($html);
    Assert::true(libxml_use_internal_errors());
    Assert::equal($errors, libxml_get_errors());
} finally {
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
}
