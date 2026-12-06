<?php

declare(strict_types=1);

namespace Webconsulting\AstryxTypo3\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Webconsulting\AstryxTypo3\Data\AstryxSiteDefinitions;

/**
 * A home page card without a link is filled with Desiderio's demo value
 * (https://example.com/desiderio/link_N) by the fixture resolver: a crawl of the
 * lab's sites on 2026-12-05 found nine such links on the Astryx home page.
 */
final class HomeLinksTest extends TestCase
{
    public function testEveryHomeCardLinksSomewhereReal(): void
    {
        $cards = 0;
        foreach (AstryxSiteDefinitions::homeContent() as $block) {
            foreach (['items', 'steps'] as $collection) {
                foreach ($block['fixture'][$collection] ?? [] as $item) {
                    if (!is_array($item) || !isset($item['title'], $item['text'])) {
                        continue;
                    }
                    $cards++;
                    $link = (string)($item['link'] ?? '');
                    self::assertNotSame('', $link, (string)$item['title']);
                    self::assertStringNotContainsString('example.com', $link);
                }
            }
        }
        self::assertGreaterThanOrEqual(9, $cards);
    }
}
