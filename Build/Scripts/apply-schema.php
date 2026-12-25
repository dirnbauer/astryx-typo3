<?php

/**
 * Apply the additive schema changes for this extension's content elements.
 *
 * Why this exists rather than `extension:setup`
 * ---------------------------------------------
 * tt_content in this installation carries well over five hundred columns —
 * Desiderio's 244 elements, Innesto's, and every plugin's. InnoDB checks, at
 * ALTER time, whether a row could exceed half a page (8126 bytes) and counts
 * every variable-length column's worst case toward that. The table is past
 * that line, so MariaDB refuses to add ANY column, of any type, including a
 * two-byte integer. `extension:setup` reports success and silently applies
 * nothing.
 *
 * With ROW_FORMAT=DYNAMIC — which this table already uses — that check is
 * conservative: variable-length columns overflow to off-page storage at
 * runtime, so the real rows fit comfortably. Turning innodb_strict_mode off
 * for the duration of the migration downgrades the check to a warning, which
 * is MariaDB's documented behaviour for exactly this case.
 *
 * The trade-off, stated plainly: a single record that filled several hundred
 * long text columns at once could still fail to write. A content element uses
 * the handful of fields its own type declares and leaves the rest empty, so
 * this does not happen in practice — but it is the reason the setting is not
 * simply turned off permanently.
 *
 * Only additive statements are applied. Nothing is altered, nothing dropped.
 *
 *   ddev exec php packages/astryx_typo3/Build/Scripts/apply-schema.php
 *   ddev exec php packages/astryx_typo3/Build/Scripts/apply-schema.php --apply
 */

use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Schema\SchemaMigrator;
use TYPO3\CMS\Core\Database\Schema\SqlReader;
use TYPO3\CMS\Core\Utility\GeneralUtility;

$extensionRoot = realpath(dirname(__DIR__, 2));
if ($extensionRoot === false) {
    fwrite(STDERR, "Could not resolve extension root directory.\n");
    exit(1);
}

$autoloadCandidates = [];
if (basename(dirname(__DIR__, 3)) === 'packages') {
    $autoloadCandidates[] = dirname(__DIR__, 4) . '/vendor/autoload.php';
}
if (basename(dirname(__DIR__, 4)) === 'vendor') {
    $autoloadCandidates[] = dirname(__DIR__, 5) . '/vendor/autoload.php';
}
if (($cwd = getcwd()) !== false) {
    $autoloadCandidates[] = $cwd . '/vendor/autoload.php';
}

$autoloadPath = null;
foreach (array_values(array_unique($autoloadCandidates)) as $candidate) {
    if (is_file($candidate)) {
        $autoloadPath = $candidate;
        break;
    }
}

if ($autoloadPath === null) {
    fwrite(STDERR, "Could not locate owning Composer project vendor/autoload.php.\n");
    exit(1);
}

$classLoader = require $autoloadPath;
if (!$classLoader instanceof \Composer\Autoload\ClassLoader) {
    fwrite(STDERR, "Composer autoloader did not return a ClassLoader instance.\n");
    exit(1);
}

$installedPath = \Composer\InstalledVersions::isInstalled('webconsulting/astryx-typo3')
    ? \Composer\InstalledVersions::getInstallPath('webconsulting/astryx-typo3')
    : null;
if (!is_string($installedPath) || realpath($installedPath) !== $extensionRoot) {
    fwrite(
        STDERR,
        sprintf(
            "Refusing to run: %s does not own this webconsulting/astryx-typo3 installation (%s).\n",
            $autoloadPath,
            $extensionRoot,
        ),
    );
    exit(1);
}

SystemEnvironmentBuilder::run(0, SystemEnvironmentBuilder::REQUESTTYPE_CLI);
$container = Bootstrap::init($classLoader);

/** Additive only: never "change", which would rewrite existing columns. */
const SAFE_GROUPS = ['create_table', 'add'];

$apply = is_array($_SERVER['argv'] ?? null) && in_array('--apply', $_SERVER['argv'], true);

$sqlReader = $container->get(SqlReader::class);
$statements = $sqlReader->getCreateTableStatementArray($sqlReader->getTablesDefinitionString());
$migrator = $container->get(SchemaMigrator::class);

$selected = [];
$counts = [];
foreach ($migrator->getUpdateSuggestions($statements) as $groups) {
    foreach ($groups as $type => $sqlList) {
        $counts[$type] = ($counts[$type] ?? 0) + count($sqlList);
        if (!in_array($type, SAFE_GROUPS, true)) {
            continue;
        }
        foreach ($sqlList as $hash => $sql) {
            $selected[$hash] = $sql;
        }
    }
}

echo 'pending by type: ', json_encode($counts), "\n";
echo 'additive statements: ', count($selected), "\n";

if ($selected === []) {
    echo "Schema is up to date.\n";
    exit(0);
}

if (!$apply) {
    foreach (array_slice($selected, 0, 5) as $sql) {
        echo '  ', substr($sql, 0, 110), "\n";
    }
    echo "\nRun with --apply to execute.\n";
    exit(0);
}

$connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tt_content');
$strict = $connection->executeQuery('SELECT @@innodb_strict_mode')->fetchOne();
$connection->executeStatement('SET SESSION innodb_strict_mode = OFF');

try {
    $result = $migrator->migrate($statements, $selected);
} finally {
    $connection->executeStatement('SET SESSION innodb_strict_mode = ' . ((int)$strict === 1 ? 'ON' : 'OFF'));
}

$failed = array_filter($result);
foreach (array_slice($failed, 0, 3) as $error) {
    echo 'FAILED: ', substr((string)$error, 0, 180), "\n";
}
printf("applied %d statement(s), %d failed\n", count($selected) - count($failed), count($failed));
exit($failed === [] ? 0 : 1);
