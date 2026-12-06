<?php

declare(strict_types=1);

namespace Webconsulting\AstryxTypo3\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Card titles wrap inside the card: a crawl of the lab's sites on 2026-12-05 found
 * "Seitenverhältnis" running out of a 153px card on a phone in the script-font
 * themes (matcha, y2k). Checked in the partial and in the built stylesheet.
 */
final class CardTitleWrapTest extends TestCase
{
    public function testCardTitlesHyphenateAndBreak(): void
    {
        $root = dirname(__DIR__, 2);
        $partial = (string)file_get_contents($root . '/Resources/Private/Css/components/03-card.css');
        self::assertMatchesRegularExpression('/\.astryx-card-title \{[^}]*hyphens: auto;[^}]*overflow-wrap: break-word;/s', $partial);
        $built = (string)file_get_contents($root . '/Resources/Public/Css/astryx-components.css');
        self::assertMatchesRegularExpression('/\.astryx-card-title\{[^}]*hyphens: ?auto;[^}]*overflow-wrap: ?break-word/', $built);
    }
}
