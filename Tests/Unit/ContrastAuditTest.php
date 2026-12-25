<?php

declare(strict_types=1);

namespace Webconsulting\AstryxTypo3\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The home page and the FAQ say every theme meets WCAG 2.2 AA. That is only
 * true while Build/Scripts/audit-contrast.mjs passes over the stylesheets that
 * ship, so the unit suite runs it.
 *
 * The audit measures the hand-listed token pairs and every rule that paints a
 * colour on a background of its own, theme by theme (rulePairs()), and it
 * fails when a theme rule lacks the nested-theme boundary. Both gaps were real:
 * the error badge of nineteen dark themes stood at 2.6:1 while the audit
 * passed, and the theme overview showed chocolate's and matcha's success badge
 * at 4.27:1 with neutral's fill.
 */
final class ContrastAuditTest extends TestCase
{
    /** @var array{status: int, text: string}|null */
    private static ?array $auditResult = null;

    #[Test]
    public function everyThemeMeetsWcag22AaInLightAndDark(): void
    {
        ['status' => $status, 'text' => $text] = self::runAudit();

        self::assertSame(0, $status, $text);
        self::assertStringContainsString('No contrast failures against WCAG 2.2 AA.', $text);
        self::assertMatchesRegularExpression('/Rule pairs read from the stylesheets: [1-9]\d+/', $text);
    }

    #[Test]
    public function siteTextsStateTheNumberOfPairsTheAuditChecks(): void
    {
        ['text' => $text] = self::runAudit();
        if (preg_match('/Checked (\d+) colour pairs/', $text, $m) !== 1) {
            self::fail('The audit does not say how many pairs it checked.');
        }
        $stated = number_format((int)$m[1]);

        $definitions = (string)file_get_contents(dirname(__DIR__, 2) . '/Classes/Data/AstryxSiteDefinitions.php');
        preg_match_all('/([\d,]+) colour pairs/', $definitions, $all);
        self::assertNotEmpty($all[1]);
        foreach ($all[1] as $count) {
            self::assertSame($stated, $count, 'AstryxSiteDefinitions states ' . $count . ' colour pairs; the audit checks ' . $stated);
        }
    }

    /**
     * @return array{status: int, text: string}
     */
    private static function runAudit(): array
    {
        if (self::$auditResult !== null) {
            return self::$auditResult;
        }

        $node = trim((string)shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            self::markTestSkipped('node is not installed; run `node Build/Scripts/audit-contrast.mjs`.');
        }
        $root = dirname(__DIR__, 2);
        $output = [];
        $status = 0;
        exec(escapeshellarg($node) . ' ' . escapeshellarg($root . '/Build/Scripts/audit-contrast.mjs') . ' 2>&1', $output, $status);

        return self::$auditResult = [
            'status' => $status,
            'text' => implode("\n", $output),
        ];
    }
}
