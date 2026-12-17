<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Parser;

use DOMDocument;
use DOMXPath;
use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;

/** @internal */
final class HtmlDocument
{
    public static function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        // Portal fragments omit the encoding. Suppress HTML5 warnings locally, preserving the caller's libxml state.
        if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new ScraperException('Unable to parse the portal HTML.');
        }

        return new DOMXPath($document);
    }
}
