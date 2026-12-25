<?php

declare(strict_types=1);

namespace Webconsulting\AstryxTypo3\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Webconsulting\AstryxTypo3\Data\AstryxSiteDefinitions;
use Webconsulting\Desiderio\Data\Showcase\ShowcasePricing;

/**
 * The Astryx home page sells the same plans and the same open-source model
 * as Desiderio, with every price read from Desiderio's ShowcasePricing.
 */
final class AstryxPricingTest extends TestCase
{
    public function testThePlansShowThePricesOfThePriceSource(): void
    {
        $tiers = $this->pricingBlocks()[0]['tiers'];

        self::assertSame(array_column(ShowcasePricing::plans(), 'name'), array_column($tiers, 'title'));
        self::assertSame(array_column(ShowcasePricing::plans(), 'price'), array_column($tiers, 'value'));
    }

    public function testNoPriceIsTypedTwice(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/Classes/Data/AstryxSiteDefinitions.php');

        self::assertDoesNotMatchRegularExpression('/€\s?\d/u', $source, 'Prices come from ShowcasePricing.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pricingBlocks(): array
    {
        $blocks = [];
        foreach (AstryxSiteDefinitions::homeContent() as $element) {
            if ($element['ctype'] === 'astryx_typo3_pricinglicencetiers') {
                $blocks[] = $element['fixture'];
            }
        }
        self::assertCount(2, $blocks);

        return $blocks;
    }
}
