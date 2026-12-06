<?php

declare(strict_types=1);

namespace Webconsulting\AstryxTypo3\Command;

use Doctrine\DBAL\ArrayParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\AstryxTypo3\Data\AstryxSiteDefinitions;
use Webconsulting\Desiderio\Library\ElementCatalog;
use Webconsulting\Desiderio\Seeding\CollectionCleanupService;
use Webconsulting\Desiderio\Seeding\ContentBlockCollectionMap;
use Webconsulting\Desiderio\Seeding\ContentElementSeeder;
use Webconsulting\Desiderio\Seeding\DatabaseSchemaHelper;
use Webconsulting\Desiderio\Seeding\DesiderioContentCleaner;
use Webconsulting\Desiderio\Seeding\LiveWorkspaceQueryHelper;
use Webconsulting\Desiderio\Seeding\SeedPageUpserter;
use Webconsulting\Desiderio\Seeding\StyleguideCollectionAliasPolicy;
use Webconsulting\Desiderio\Seeding\StyleguideDemoValueGenerator;
use Webconsulting\Desiderio\Seeding\StyleguideFixtureResolver;

/**
 * Build (or bring up to date) the page tree of the Astryx showcase site.
 *
 * Idempotent: pages are matched by parent plus title-or-slug, so running this
 * again after adding a chapter adds that chapter and leaves everything else,
 * including any content an editor changed in the backend, where it is.
 *
 * The tree only — the content elements that fill the chapter pages are seeded
 * separately once they exist, and the site configuration YAML is written by
 * hand from the root uid this command prints.
 */
#[AsCommand(
    name: 'astryx-typo3:site:seed',
    description: 'Create or update the Astryx showcase site page tree.'
)]
final class SeedAstryxSiteCommand extends Command
{
    /** Space between sorting values, so a page can be moved between two others. */
    private const SORTING_STEP = 256;

    /** fileadmin subfolder the chapter pages' demo images land in. */
    private const FAL_FOLDER = 'astryx-typo3-site';

    /** Shared collection table of every navigation element's items. */
    private const NAV_ITEM_TABLE = 'astryx_typo3_nav_item';

    private ?DesiderioContentCleaner $contentCleaner = null;

    /** @var list<string>|null */
    private ?array $ownCTypes = null;

    /**
     * Pages below the site root by slug (without the leading slash), for
     * {{page:<slug>}} links in fixtures; filled once the tree exists.
     *
     * @var array<string, int>
     */
    private array $pageLinks = [];

    private int $rootPageUid = 0;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
        private readonly DatabaseSchemaHelper $databaseSchema,
        private readonly LiveWorkspaceQueryHelper $liveWorkspaceQueryHelper,
        private readonly StorageRepository $storageRepository,
        private readonly ElementCatalog $elementCatalog,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('parent', null, InputOption::VALUE_REQUIRED, 'Page uid the site root is created below. Use 0 for the page tree root.', '0')
            ->addOption('content', null, InputOption::VALUE_NONE, 'Also fill each chapter page with its group\'s elements, from their fixture.json. Replaces the content this command seeded before; anything an editor added by hand stays.')
            ->addOption('include-video', null, InputOption::VALUE_NONE, 'Include video/demo elements in seeded showcase content. Disabled by default.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print what would be created or updated and change nothing.')
            ->addOption('allow-production', null, InputOption::VALUE_NONE, 'Run even when the application context is Production.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Seeding writes live records directly, so a workspace context would
        // silently produce rows nobody can publish.
        $workspaceAspectId = $this->context->getPropertyFromAspect('workspace', 'id', 0);
        $workspaceId = is_numeric($workspaceAspectId) ? (int)$workspaceAspectId : 0;
        if ($workspaceId !== 0) {
            $io->error(sprintf('Refusing to seed inside workspace #%d. Switch to the live workspace first.', $workspaceId));
            return self::FAILURE;
        }
        if (!(bool)$input->getOption('allow-production') && Environment::getContext()->isProduction()) {
            $io->error('Refusing to run in Production application context. Pass --allow-production on a sandbox only.');
            return self::FAILURE;
        }

        $parentOption = $input->getOption('parent');
        $parentPid = is_numeric($parentOption) ? (int)$parentOption : 0;
        $dryRun = (bool)$input->getOption('dry-run');

        $chapters = AstryxSiteDefinitions::chapters();
        $supportPages = AstryxSiteDefinitions::supportPages();

        if ($dryRun) {
            $io->section('Would seed');
            $io->listing([
                sprintf('Site root "%s" below page %d', AstryxSiteDefinitions::ROOT_TITLE, $parentPid),
                sprintf('%d chapter pages below the Components hub', count($chapters)),
                sprintf('%d support pages (hub, legal, error)', count($supportPages)),
            ]);
            return self::SUCCESS;
        }

        Bootstrap::initializeBackendAuthentication();

        $now = time();
        $pageColumns = $this->databaseSchema->getColumnNames('pages');
        $upserter = new SeedPageUpserter($this->connectionPool, $this->databaseSchema, $this->liveWorkspaceQueryHelper);

        // ------------------------------------------------------------ root
        // Deliberately NOT the shared upsert: that matches on title OR slug,
        // and every site root in an installation has the slug "/" at page-tree
        // level. Matching a root by slug would adopt — and overwrite — whatever
        // other site happens to sit next to this one. Title alone identifies it.
        $rootAttributes = [
            'is_siteroot' => 1,
            'backend_layout' => AstryxSiteDefinitions::LAYOUT_STARTPAGE,
            'backend_layout_next_level' => AstryxSiteDefinitions::LAYOUT_CONTENTPAGE,
            'abstract' => 'The Astryx design system, server-rendered for TYPO3.',
            // The home page's meta description (it had none; found by a crawl of the lab's sites on 2026-12-05).
            'description' => AstryxSiteDefinitions::ROOT_DESCRIPTION,
        ];
        $existingRootUid = $this->findRootPageUid($parentPid, AstryxSiteDefinitions::ROOT_TITLE);
        if ($existingRootUid !== null) {
            $upserter->update(
                $existingRootUid,
                AstryxSiteDefinitions::ROOT_TITLE,
                AstryxSiteDefinitions::ROOT_SLUG,
                self::SORTING_STEP,
                $now,
                $pageColumns,
                $rootAttributes,
            );
            $rootUid = $existingRootUid;
        } else {
            $rootUid = $upserter->create(
                $parentPid,
                AstryxSiteDefinitions::ROOT_TITLE,
                AstryxSiteDefinitions::ROOT_SLUG,
                self::SORTING_STEP,
                $now,
                $pageColumns,
                $rootAttributes,
            );
        }

        $created = [];
        $supportUids = [];
        $sorting = self::SORTING_STEP;
        $hubUid = 0;
        $legalUids = [];
        $errorUid = 0;
        $searchUid = 0;

        // -------------------------------------------------- support pages
        foreach ($supportPages as $page) {
            $sorting += self::SORTING_STEP;
            $uid = $this->upsertPage(
                $upserter,
                $rootUid,
                $page['title'],
                '/' . $page['slug'],
                $sorting,
                $now,
                $pageColumns,
                [
                    'backend_layout' => $page['layout'],
                    'backend_layout_next_level' => AstryxSiteDefinitions::LAYOUT_CONTENTPAGE,
                    'abstract' => $page['abstract'],
                    'description' => $page['abstract'],
                    'nav_hide' => $page['navHide'] ? 1 : 0,
                    'no_index' => $page['noIndex'] ? 1 : 0,
                ],
            );
            $created[$page['title']] = $uid;
            $supportUids[$page['slug']] = $uid;

            if ($page['role'] === 'hub') {
                $hubUid = $uid;
            } elseif ($page['role'] === 'legal') {
                $legalUids[] = $uid;
            } elseif ($page['role'] === 'error') {
                $errorUid = $uid;
            } elseif ($page['role'] === 'search') {
                $searchUid = $uid;
            }
        }

        // ------------------------------------------------------- chapters
        $chapterSorting = self::SORTING_STEP;
        foreach ($chapters as $chapter) {
            $chapterSorting += self::SORTING_STEP;
            $uid = $this->upsertPage(
                $upserter,
                $hubUid,
                $chapter['title'],
                '/components/' . $chapter['slug'],
                $chapterSorting,
                $now,
                $pageColumns,
                [
                    'backend_layout' => AstryxSiteDefinitions::LAYOUT_CONTENTPAGE,
                    'abstract' => $chapter['abstract'],
                    'description' => $chapter['abstract'],
                    // Each chapter wears a different theme, so walking the hub
                    // shows what switching one actually does.
                    'tx_desiderioastryx_theme' => $chapter['theme'],
                ],
            );
            $created[$chapter['title']] = $uid;
        }

        // ---------------------------------------------- theme detail pages
        $themesUid = $created['Themes'] ?? 0;
        $themePages = [];
        if ($themesUid > 0) {
            $themeSorting = self::SORTING_STEP;
            foreach (AstryxSiteDefinitions::themes() as $theme) {
                $id = is_string($theme['id'] ?? null) ? $theme['id'] : '';
                if ($id === '') {
                    continue;
                }
                $themeSorting += self::SORTING_STEP;
                $themePages[$id] = $this->upsertPage(
                    $upserter,
                    $themesUid,
                    (string)($theme['name'] ?? $id),
                    '/themes/' . $id,
                    $themeSorting,
                    $now,
                    $pageColumns,
                    [
                        'backend_layout' => AstryxSiteDefinitions::LAYOUT_CONTENTPAGE,
                        'abstract' => (string)($theme['character'] ?? ''),
                        'description' => (string)($theme['character'] ?? ''),
                        'nav_hide' => 1,
                        // The whole point of the page: it wears the theme it is about.
                        'tx_desiderioastryx_theme' => $id,
                    ],
                );
            }
        }

        if ((bool)$input->getOption('content')) {
            $this->rootPageUid = $rootUid;
            $this->pageLinks = $this->collectPageLinks($rootUid);
            $this->seedChapterContent($io, $created, $chapters, $now, (bool)$input->getOption('include-video'));
            $this->seedHomeContent($io, $rootUid, $hubUid, $created['Themes'] ?? 0, $now);
            $this->seedSupportContent($io, $supportUids, $now);
            $this->seedThemePages($io, $themePages, $now);
            $this->seedSearchContent($io, $searchUid, $now);
            $this->seedHubContent($io, $hubUid, $created, $chapters, $now);
        }

        // Outside the --content branch on purpose: a German page record is part
        // of the tree, not of the demo content, and the language switch in the
        // footer stays half-dead without one.
        $this->seedPageTranslations($io, $rootUid, $now);

        $io->success(sprintf('Astryx site tree seeded — root page uid %d.', $rootUid));

        $io->section('Next: write config/sites/astryx-typo3/');
        $io->listing([
            sprintf('rootPageId: %d', $rootUid),
            sprintf('errorHandling 404 target: t3://page?uid=%d', $errorUid),
            sprintf('astryx.footer.legalPageIds: \'%s\'', implode(',', $legalUids)),
            sprintf('astryx.search.targetPageId: \'%d\' (and search.enabled: true)', $searchUid),
            'The search page needs the webconsulting/astryx-typo3-search set '
                . 'and a Solr connection — see the Search section of the README.',
        ]);

        $rows = [];
        foreach ($created as $title => $uid) {
            $rows[] = [$uid, $title];
        }
        $io->table(['uid', 'page'], $rows);

        return self::SUCCESS;
    }

    /**
     * Put every element of a group onto its chapter page, in matrix order.
     *
     * The copy comes from each element's own fixture.json, which describes what
     * the element is — that is what makes the chapter a catalog rather than a
     * demo of one fictional company.
     *
     * @param array<string, int> $pages title => uid
     * @param list<array{group: string, title: string}> $chapters
     */
    private function seedChapterContent(SymfonyStyle $io, array $pages, array $chapters, int $now, bool $includeVideo): void
    {
        $manifestPath = GeneralUtility::getFileAbsFileName(
            'EXT:astryx_typo3/Resources/Private/Data/astryx-content-groups.json',
        );
        $manifest = json_decode((string)file_get_contents($manifestPath), true);
        if (!is_array($manifest['groups'] ?? null)) {
            $io->warning('No group manifest — run Build/Scripts/scaffold-content-elements.php --derive.');
            return;
        }

        $byGroup = [];
        foreach ($manifest['groups'] as $entry) {
            $byGroup[$entry['group']] = $entry['elements'] ?? [];
        }

        $catalog = [];
        foreach ($this->elementCatalog->getElements() as $element) {
            $catalog[$element['cType']] = $element;
        }

        $resolver = new StyleguideFixtureResolver(
            $this->databaseSchema,
            new StyleguideDemoValueGenerator(),
            new StyleguideCollectionAliasPolicy($this->databaseSchema),
        );
        $seeder = new ContentElementSeeder(
            $this->connectionPool,
            $this->storageRepository,
            $this->databaseSchema,
            self::FAL_FOLDER,
            1777300001,
        );
        $columns = $this->databaseSchema->getColumnNames('tt_content');

        $seeded = 0;
        foreach ($chapters as $chapter) {
            $pageUid = $pages[$chapter['title']] ?? 0;
            $elements = $byGroup[$chapter['group']] ?? [];
            if ($pageUid === 0 || $elements === []) {
                continue;
            }

            // Only element types this seeder places are replaced: core
            // elements an editor added to a chapter page survive a reseed.
            $this->cleanSeededContent($pageUid, $now);

            $sorting = 0;
            foreach ($elements as $element) {
                $cType = $element['ctype'];
                if (!$includeVideo && $this->isVideoElement((string)$cType)) {
                    continue;
                }
                $record = $catalog[$cType] ?? null;
                if ($record === null) {
                    continue;
                }
                $sorting += self::SORTING_STEP;
                $fixture = $this->withPageLinks($record['fixture']);
                $contentData = $resolver->buildContentInsert(
                    $pageUid,
                    $cType,
                    $record['name'],
                    $fixture,
                    $sorting,
                    $now,
                    $columns,
                );
                [$contentData['row'], $contentData['collections']] = $this->keepEmptyValues($contentData['row'], $contentData['collections'], $fixture);
                $seeder->insert($pageUid, $now, $contentData);
                $seeded++;
            }
            $this->resolveElementAnchors($pageUid);

            $io->writeln(sprintf('  %-28s %d elements', $chapter['title'], count($elements)));
        }

        $io->writeln(sprintf("\n%d elements placed across %d chapter pages.", $seeded, count($chapters)));
    }

    private function isVideoElement(string $cType): bool
    {
        return str_contains($cType, 'video') || $cType === 'astryx_typo3_featuredemo';
    }

    /**
     * The home page: a marketing page assembled from the catalog's own elements,
     * which is the only honest way to sell them.
     */
    private function seedHomeContent(SymfonyStyle $io, int $rootUid, int $hubUid, int $themesUid, int $now): void
    {
        $resolver = new StyleguideFixtureResolver(
            $this->databaseSchema,
            new StyleguideDemoValueGenerator(),
            new StyleguideCollectionAliasPolicy($this->databaseSchema),
        );
        $seeder = new ContentElementSeeder(
            $this->connectionPool,
            $this->storageRepository,
            $this->databaseSchema,
            self::FAL_FOLDER,
            1777300002,
        );
        $columns = $this->databaseSchema->getColumnNames('tt_content');

        $catalog = [];
        foreach ($this->elementCatalog->getElements() as $element) {
            $catalog[$element['cType']] = $element;
        }

        $this->cleanSeededContent($rootUid, $now);

        $sorting = 0;
        $placed = 0;
        foreach (AstryxSiteDefinitions::homeContent() as $block) {
            $record = $catalog[$block['ctype']] ?? null;
            if ($record === null) {
                $io->warning(sprintf('Home page references %s, which is not in the catalog.', $block['ctype']));
                continue;
            }

            // The links are written against page roles, not uids, because the
            // uids only exist once this run has created the pages.
            $fixture = json_decode(strtr(json_encode($block['fixture'], JSON_THROW_ON_ERROR), [
                '__HUB__' => (string)$hubUid,
                '__THEMES__' => (string)($themesUid ?: $hubUid),
            ]), true, 512, JSON_THROW_ON_ERROR);

            $sorting += self::SORTING_STEP;
            $seeder->insert($rootUid, $now, $resolver->buildContentInsert(
                $rootUid,
                $block['ctype'],
                $record['name'],
                $fixture,
                $sorting,
                $now,
                $columns,
            ));
            $placed++;
        }

        $io->writeln(sprintf('  %-28s %d elements', 'Home', $placed));
    }

    /**
     * Fill the legal and error pages with their prose.
     *
     * One Rich Text element per page, from AstryxSiteDefinitions::supportContent().
     * Without this pass the imprint, privacy, accessibility and 404 pages render
     * their title over an empty band.
     *
     * @param array<string, int> $supportUids page uid keyed by slug
     */
    private function seedSupportContent(SymfonyStyle $io, array $supportUids, int $now): void
    {
        $resolver = new StyleguideFixtureResolver(
            $this->databaseSchema,
            new StyleguideDemoValueGenerator(),
            new StyleguideCollectionAliasPolicy($this->databaseSchema),
        );
        $seeder = new ContentElementSeeder(
            $this->connectionPool,
            $this->storageRepository,
            $this->databaseSchema,
            self::FAL_FOLDER,
            1777300003,
        );
        $columns = $this->databaseSchema->getColumnNames('tt_content');

        $catalog = [];
        foreach ($this->elementCatalog->getElements() as $element) {
            $catalog[$element['cType']] = $element;
        }

        $cType = 'astryx_typo3_richtext';
        $record = $catalog[$cType] ?? null;
        if ($record === null) {
            $io->warning(sprintf('Support pages need %s, which is not in the catalog.', $cType));
            return;
        }
        $placed = 0;
        foreach (AstryxSiteDefinitions::supportContent() as $slug => $copy) {
            $pageUid = $supportUids[$slug] ?? 0;
            if ($pageUid === 0) {
                $io->warning(sprintf('No page for support content "%s".', $slug));
                continue;
            }

            $this->cleanSeededContent($pageUid, $now);

            $seeder->insert($pageUid, $now, $resolver->buildContentInsert(
                $pageUid,
                $cType,
                $record['name'],
                [
                    // The page title is already the one visible h1, so these
                    // headings are written to add something rather than repeat
                    // it. An empty value is not an option: the fixture resolver
                    // treats empty as unspecified and invents a demo heading.
                    'header' => $copy['header'],
                    'bodytext' => $copy['bodytext'],
                    'width' => 'md',
                    'align' => 'start',
                    'tone' => 'body',
                ],
                self::SORTING_STEP,
                $now,
                $columns,
            ));
            $placed++;
        }

        $io->writeln(sprintf('  %-28s %d pages', 'Legal and error pages', $placed));
    }

    /**
     * The search page: one lead paragraph, then EXT:solr's results plugin.
     *
     * The plugin is not a Content Block, so it cannot go through the fixture
     * resolver the rest of the seeder uses — it is a plain tt_content row. It
     * is still cleaned up on re-seed, because the cleaner is told about its
     * CType explicitly; without that the page would gain a second plugin on
     * every run.
     *
     * The page is seeded whether or not Solr is configured. An unconfigured
     * plugin renders EXT:solr's own "search unavailable" notice, which this
     * theme skins — and a page that exists is what makes the site setting
     * `astryx.search.targetPageId` something an editor can point at.
     */
    private function seedSearchContent(SymfonyStyle $io, int $searchUid, int $now): void
    {
        if ($searchUid === 0) {
            $io->warning('No search page was created, so its content was skipped.');
            return;
        }

        $resolver = new StyleguideFixtureResolver(
            $this->databaseSchema,
            new StyleguideDemoValueGenerator(),
            new StyleguideCollectionAliasPolicy($this->databaseSchema),
        );
        $seeder = new ContentElementSeeder(
            $this->connectionPool,
            $this->storageRepository,
            $this->databaseSchema,
            self::FAL_FOLDER,
            1777300004,
        );
        $columns = $this->databaseSchema->getColumnNames('tt_content');

        $this->cleanSeededContent($searchUid, $now, [AstryxSiteDefinitions::SEARCH_PLUGIN_CTYPE]);

        $cType = 'astryx_typo3_leadparagraph';
        $record = null;
        foreach ($this->elementCatalog->getElements() as $element) {
            if ($element['cType'] === $cType) {
                $record = $element;
                break;
            }
        }

        if ($record === null) {
            $io->warning(sprintf('The search page needs %s, which is not in the catalog.', $cType));
        } else {
            $seeder->insert($searchUid, $now, $resolver->buildContentInsert(
                $searchUid,
                $cType,
                $record['name'],
                [
                    // No header: the page title is already the visible h1, and
                    // a second "Search" above the field would only repeat it.
                    'lead' => AstryxSiteDefinitions::SEARCH_LEAD,
                    'width' => 'lg',
                    'align' => 'start',
                ],
                self::SORTING_STEP,
                $now,
                $columns,
            ));
        }

        $connection = $this->connectionPool->getConnectionForTable('tt_content');
        $row = [
            'pid' => $searchUid,
            'CType' => AstryxSiteDefinitions::SEARCH_PLUGIN_CTYPE,
            'colPos' => 0,
            'sorting' => self::SORTING_STEP * 2,
            'header' => 'Search results',
            // Layout 100 is "hidden" in core's header layouts: the plugin
            // carries its own visually hidden heading.
            'header_layout' => '100',
            'tstamp' => $now,
            'crdate' => $now,
        ];
        // getColumnNames() returns name => true, so the column list is already
        // in the shape array_intersect_key wants.
        $connection->insert('tt_content', array_intersect_key($row, $columns));

        $io->writeln(sprintf('  %-28s page %d', 'Search page', $searchUid));
    }

    /**
     * Fill each theme's detail page with the shared showcase cross-section.
     *
     * Every page gets the SAME elements in the same order. That is what makes
     * them worth having: a reader can open two themes side by side and the only
     * thing that differs is the theme. Picking flattering elements per theme
     * would produce twenty prettier pages that cannot be compared with each
     * other.
     *
     * @param array<string, int> $themePages page uid keyed by theme id
     */
    private function seedThemePages(SymfonyStyle $io, array $themePages, int $now): void
    {
        if ($themePages === []) {
            return;
        }

        $resolver = new StyleguideFixtureResolver(
            $this->databaseSchema,
            new StyleguideDemoValueGenerator(),
            new StyleguideCollectionAliasPolicy($this->databaseSchema),
        );
        $seeder = new ContentElementSeeder(
            $this->connectionPool,
            $this->storageRepository,
            $this->databaseSchema,
            self::FAL_FOLDER,
            1777300004,
        );
        $columns = $this->databaseSchema->getColumnNames('tt_content');

        $catalog = [];
        foreach ($this->elementCatalog->getElements() as $element) {
            $catalog[$element['cType']] = $element;
        }

        $showcase = AstryxSiteDefinitions::themeShowcaseElements();
        $missing = array_values(array_filter($showcase, static fn(string $cType): bool => !isset($catalog[$cType])));
        if ($missing !== []) {
            $io->warning(sprintf('Showcase elements not in the catalog: %s', implode(', ', $missing)));
        }

        $pages = 0;
        $placed = 0;
        foreach ($themePages as $pageUid) {
            $this->cleanSeededContent($pageUid, $now);

            $sorting = 0;
            foreach ($showcase as $cType) {
                $record = $catalog[$cType] ?? null;
                if ($record === null) {
                    continue;
                }

                $sorting += self::SORTING_STEP;
                $fixture = $this->withPageLinks($record['fixture']);
                $contentData = $resolver->buildContentInsert(
                    $pageUid,
                    $cType,
                    $record['name'],
                    $fixture,
                    $sorting,
                    $now,
                    $columns,
                );
                [$contentData['row'], $contentData['collections']] = $this->keepEmptyValues($contentData['row'], $contentData['collections'], $fixture);
                $seeder->insert($pageUid, $now, $contentData);
                $placed++;
            }
            $pages++;
        }

        $io->writeln(sprintf('  %-28s %d pages, %d elements', 'Theme detail pages', $pages, $placed));
    }

    /**
     * Give every managed page a German record, so the language switch has
     * somewhere to go.
     *
     * The switch was already in the footer and already worked — from /de/ it
     * offered English. From English it offered nothing, because TYPO3 marks a
     * language "available" on a page only when a record exists for it, and the
     * German tree was empty. The asymmetry looked like a broken switch and was
     * really a missing translation.
     *
     * These are page records, not translated content: the site's German is a
     * fallback (fallbackType: fallback), so an untranslated element still
     * renders its English text. What the record buys is the switch, the
     * hreflang alternate, and somewhere for an editor to put a German title.
     *
     * Titles the map does not name — the theme pages — keep the English one,
     * because Harbour and Matcha are proper nouns in either language.
     */
    private function seedPageTranslations(SymfonyStyle $io, int $rootUid, int $now): void
    {
        $columns = $this->databaseSchema->getColumnNames('pages');
        foreach (['sys_language_uid', 'l10n_parent'] as $required) {
            if (!isset($columns[$required])) {
                $io->warning(sprintf('pages has no %s column — skipping translations.', $required));
                return;
            }
        }

        $titles = AstryxSiteDefinitions::germanPageTitles();
        $connection = $this->connectionPool->getConnectionForTable('pages');

        // no_index belongs to EXT:seo; without it the translation keeps the default.
        $noIndex = isset($columns['no_index']) ? ', no_index' : '';
        $originals = $connection->fetchAllAssociative(
            'SELECT uid, pid, title, slug, doktype, sorting, nav_hide, is_siteroot, tx_desiderioastryx_theme' . $noIndex . ' FROM pages'
            . ' WHERE deleted = 0 AND sys_language_uid = 0'
            . ' AND (uid = ? OR pid = ? OR pid IN (SELECT p.uid FROM (SELECT uid FROM pages WHERE pid = ? AND deleted = 0) p))',
            [$rootUid, $rootUid, $rootUid],
        );

        $created = 0;
        $updated = 0;
        $duplicatesRemoved = 0;
        $dataMap = [];
        foreach ($originals as $page) {
            $uid = (int)$page['uid'];
            $title = (string)$page['title'];
            $german = $titles[$title] ?? $title;

            $existingUids = array_map('intval', $connection->fetchFirstColumn(
                'SELECT uid FROM pages WHERE deleted = 0 AND sys_language_uid = 1 AND l10n_parent = ? ORDER BY uid',
                [$uid],
            ));

            $values = $this->databaseSchema->filterRow([
                'title' => $german,
                'pid' => (int)$page['pid'],
                // Keep translated site roots recognizable to EXT:solr's
                // language-aware rootline resolver.
                'is_siteroot' => (int)$page['is_siteroot'],
                'slug' => (string)$page['slug'],
                'doktype' => (int)$page['doktype'],
                'sorting' => (int)$page['sorting'],
                'nav_hide' => (int)$page['nav_hide'],
                'no_index' => (int)($page['no_index'] ?? 0),
                'tx_desiderioastryx_theme' => (string)$page['tx_desiderioastryx_theme'],
                'tstamp' => $now,
            ], $columns);

            if ($existingUids !== []) {
                $canonicalUid = array_shift($existingUids);
                $dataMap['pages'][$canonicalUid] = $values;
                $updated++;

                // Concurrent or interrupted seed runs may have created more
                // than one overlay. Preserve the oldest and soft-delete only
                // duplicate records managed by this seeder.
                foreach ($existingUids as $duplicateUid) {
                    $connection->update('pages', [
                        'deleted' => 1,
                        'tstamp' => $now,
                    ], ['uid' => $duplicateUid]);
                    $duplicatesRemoved++;
                }
                continue;
            }

            $dataMap['pages']['NEW_astryx_de_' . $uid] = array_merge($values, [
                'sys_language_uid' => 1,
                'l10n_parent' => $uid,
                'crdate' => $now,
                'hidden' => 0,
                'deleted' => 0,
            ]);
            $created++;
        }

        // DataHandler synchronizes every l10n_mode=exclude field from the
        // source, including backend_layout and backend_layout_next_level.
        // Direct inserts left these blank, causing German pages to select a
        // different PAGEVIEW template. Updating existing overlays also repairs
        // records from previous seed runs through the same core mechanism.
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, []);
        $dataHandler->process_datamap();
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException('Could not seed German page records: ' . implode('; ', $dataHandler->errorLog), 1791813601);
        }
        foreach (array_keys($dataMap['pages'] ?? []) as $id) {
            if (is_string($id) && str_starts_with($id, 'NEW') && !isset($dataHandler->substNEWwithIDs[$id])) {
                throw new \RuntimeException('German page record was not created: ' . $id, 1791813602);
            }
        }

        $io->writeln(sprintf(
            '  %-28s %d created, %d updated, %d duplicate records soft-deleted',
            'German page records',
            $created,
            $updated,
            $duplicatesRemoved,
        ));
    }

    /**
     * Fill the Components hub with a card per chapter.
     *
     * The hub had a title and nothing else — the page every "Browse the
     * catalog" button on the site points at was blank. Cards are built from the
     * chapter definitions and the uids this run created, so a chapter added to
     * AstryxSiteDefinitions::chapters() appears here without anyone editing a
     * fixture.
     *
     * @param array<string, int> $pages page uid keyed by chapter title
     * @param list<array{group: string, title: string, slug: string, theme: string, abstract: string}> $chapters
     */
    private function seedHubContent(SymfonyStyle $io, int $hubUid, array $pages, array $chapters, int $now): void
    {
        if ($hubUid === 0) {
            return;
        }

        $items = [];
        foreach ($chapters as $chapter) {
            $pageUid = $pages[$chapter['title']] ?? 0;
            if ($pageUid === 0) {
                continue;
            }
            $items[] = [
                'title' => $chapter['title'],
                'description' => $chapter['abstract'],
                'link' => 't3://page?uid=' . $pageUid,
            ];
        }

        if ($items === []) {
            return;
        }

        $resolver = new StyleguideFixtureResolver(
            $this->databaseSchema,
            new StyleguideDemoValueGenerator(),
            new StyleguideCollectionAliasPolicy($this->databaseSchema),
        );
        $seeder = new ContentElementSeeder(
            $this->connectionPool,
            $this->storageRepository,
            $this->databaseSchema,
            self::FAL_FOLDER,
            1777300005,
        );
        $columns = $this->databaseSchema->getColumnNames('tt_content');

        $catalog = [];
        foreach ($this->elementCatalog->getElements() as $element) {
            $catalog[$element['cType']] = $element;
        }

        $cType = 'astryx_typo3_menucardgrid';
        $record = $catalog[$cType] ?? null;
        if ($record === null) {
            $io->warning(sprintf('The hub needs %s, which is not in the catalog.', $cType));
            return;
        }

        $this->cleanSeededContent($hubUid, $now);

        $seeder->insert($hubUid, $now, $resolver->buildContentInsert(
            $hubUid,
            $cType,
            $record['name'],
            [
                'eyebrow' => 'The catalogue',
                'header' => '250 elements in ten editor groups',
                'lead' => 'The same groups as in the element picker. Each chapter uses one of '
                    . 'the 7 upstream Astryx themes, so you see the themes as you browse.',
                'columns' => '2',
                'tone' => 'body',
                'width' => 'lg',
                'items' => $items,
            ],
            self::SORTING_STEP,
            $now,
            $columns,
        ));

        $io->writeln(sprintf('  %-28s %d chapter cards', 'Components hub', count($items)));
    }

    /**
     * Every live default-language page below the root, by slug without its
     * leading slash: "components/hero", "themes/matcha", "search".
     *
     * @return array<string, int>
     */
    private function collectPageLinks(int $rootUid): array
    {
        $links = [];
        $parents = [$rootUid];
        for ($depth = 0; $parents !== [] && $depth < 8; $depth++) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll();
            $rows = $queryBuilder
                ->select('uid', 'slug')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($parents, ArrayParameterType::INTEGER)),
                    $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    ...$this->liveWorkspaceQueryHelper->buildLiveWorkspaceConstraints($queryBuilder, 'pages'),
                )
                ->executeQuery()
                ->fetchAllAssociative();
            $parents = [];
            foreach ($rows as $row) {
                $uid = is_numeric($row['uid'] ?? null) ? (int)$row['uid'] : 0;
                $slug = trim(is_string($row['slug'] ?? null) ? $row['slug'] : '', '/');
                if ($uid === 0) {
                    continue;
                }
                $parents[] = $uid;
                if ($slug !== '' && !isset($links[$slug])) {
                    $links[$slug] = $uid;
                }
            }
        }

        return $links;
    }

    /**
     * The fixture's empty values stay empty. The shared resolver fills every
     * empty field with a demo value — an empty link became an example.com URL,
     * an empty unit "Unit for …" — so an element could never show its "nothing
     * here" state. A field the fixture lists as "" is put back to "", at the
     * top level and in the first level of collection items. A single space
     * counts as empty too: the element library's seeder has no such rule, so
     * fixtures shared with it spell "deliberately empty" as " ", and the
     * database gets "" rather than a stray space.
     *
     * @param array<string, mixed> $row
     * @param array<string, array{table: string, column: string, items: list<array<string, mixed>>}> $collections
     * @param array<array-key, mixed> $fixture
     * @return array{0: array<string, mixed>, 1: array<string, array{table: string, column: string, items: list<array<string, mixed>>}>}
     */
    private function keepEmptyValues(array $row, array $collections, array $fixture): array
    {
        foreach ($fixture as $field => $value) {
            if (!is_string($field)) {
                continue;
            }
            if (is_string($value) && trim($value) === '' && array_key_exists($field, $row)) {
                $row[$field] = '';
                continue;
            }
            if (!is_array($value) || !array_is_list($value) || !isset($collections[$field])) {
                continue;
            }
            foreach ($value as $index => $item) {
                if (!is_array($item) || !isset($collections[$field]['items'][$index])) {
                    continue;
                }
                foreach ($item as $itemField => $itemValue) {
                    if (is_string($itemValue) && trim($itemValue) === '' && is_string($itemField) && array_key_exists($itemField, $collections[$field]['items'][$index])) {
                        $collections[$field]['items'][$index][$itemField] = '';
                    }
                }
            }
        }

        return [$row, $collections];
    }

    /**
     * Turn {{page:<slug>}} in a fixture into a link to that page of this site.
     * A slug the tree does not have links to the site root rather than to
     * nothing, so a demo button never renders as a dead link.
     *
     * @param array<array-key, mixed> $fixture
     * @return array<array-key, mixed>
     */
    private function withPageLinks(array $fixture): array
    {
        foreach ($fixture as $key => $value) {
            if (is_array($value)) {
                $fixture[$key] = $this->withPageLinks($value);
                continue;
            }
            if (!is_string($value) || !str_contains($value, '{{page:')) {
                continue;
            }
            $fixture[$key] = (string)preg_replace_callback(
                '/\{\{page:([^}]*)\}\}/',
                fn(array $match): string => 't3://page?uid=' . ($this->pageLinks[trim($match[1], '/')] ?? $this->rootPageUid),
                $value,
            );
        }

        return $fixture;
    }

    /**
     * Turn {{element:<CType>}} in the links of navigation items on a page into
     * an anchor to that element's section (`#c<uid>`, the id every element
     * renders), once the page holds its elements.
     *
     * The in-page navigation demos (anchor bar, outline rail, jump list) used
     * to link #one … #seven, which no element on the page carried. A CType the
     * page does not hold falls back to the main landmark, so a demo link never
     * points at nothing. German records copy the link and render the default
     * language's uid as their id, so the same anchor works in both languages.
     */
    private function resolveElementAnchors(int $pageUid): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::NAV_ITEM_TABLE);
        $links = $connection->fetchAllAssociative(
            'SELECT uid, link FROM ' . self::NAV_ITEM_TABLE . ' WHERE pid = ? AND deleted = 0 AND link LIKE ?',
            [$pageUid, '%{{element:%'],
        );
        if ($links === []) {
            return;
        }

        $elements = [];
        $rows = $this->connectionPool->getConnectionForTable('tt_content')->fetchAllAssociative(
            'SELECT uid, CType FROM tt_content WHERE pid = ? AND deleted = 0 AND sys_language_uid = 0 ORDER BY sorting, uid',
            [$pageUid],
        );
        foreach ($rows as $row) {
            $elements[(string)$row['CType']] ??= (int)$row['uid'];
        }

        foreach ($links as $link) {
            $resolved = (string)preg_replace_callback(
                '/\{\{element:([a-z0-9_]+)\}\}/',
                static fn(array $match): string => isset($elements[$match[1]]) ? '#c' . $elements[$match[1]] : '#main-content',
                (string)$link['link'],
            );
            $connection->update(self::NAV_ITEM_TABLE, ['link' => $resolved], ['uid' => (int)$link['uid']]);
        }
    }

    /**
     * Replace what an earlier run seeded on a page.
     *
     * Desiderio's cleaner only recognises its own `desiderio_*` types by
     * itself, so Astryx names its elements explicitly. Without them every
     * run added a second copy of each element instead of replacing it.
     *
     * @param list<string> $additionalCTypes
     */
    private function cleanSeededContent(int $pageUid, int $now, array $additionalCTypes = []): void
    {
        $this->getContentCleaner()->softDeleteSeededContent($pageUid, $now, [...$this->ownCTypes(), ...$additionalCTypes]);
    }

    /**
     * @return list<string>
     */
    private function ownCTypes(): array
    {
        if ($this->ownCTypes === null) {
            $this->ownCTypes = [];
            foreach ($this->elementCatalog->getElements() as $element) {
                if ($element['hostExtension'] === 'astryx_typo3') {
                    $this->ownCTypes[] = $element['cType'];
                }
            }
        }

        return $this->ownCTypes;
    }

    private function getContentCleaner(): DesiderioContentCleaner
    {
        return $this->contentCleaner ??= new DesiderioContentCleaner(
            $this->connectionPool,
            $this->liveWorkspaceQueryHelper,
            new CollectionCleanupService($this->connectionPool, $this->databaseSchema, $this->liveWorkspaceQueryHelper),
            new ContentBlockCollectionMap(),
        );
    }

    /**
     * Find this site's root by title within its parent — never by slug.
     *
     * Restricted to live, default-language rows so a translation or a workspace
     * version can never be mistaken for the root itself.
     */
    private function findRootPageUid(int $parentPid, string $title): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        $uid = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($parentPid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('title', $queryBuilder->createNamedParameter($title)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? (int)$uid : null;
    }

    /**
     * @param array<string, true> $columns
     * @param array<string, mixed> $attributes
     */
    private function upsertPage(
        SeedPageUpserter $upserter,
        int $parentPid,
        string $title,
        string $slug,
        int $sorting,
        int $now,
        array $columns,
        array $attributes,
    ): int {
        $existingUid = $upserter->findExistingPageUid($parentPid, $title, $slug, $columns);
        if ($existingUid !== null) {
            $upserter->update($existingUid, $title, $slug, $sorting, $now, $columns, $attributes);
            return $existingUid;
        }

        return $upserter->create($parentPid, $title, $slug, $sorting, $now, $columns, $attributes);
    }
}
