# Changelog

All notable changes to `webconsulting/astryx-typo3` are documented here.

## [Unreleased]

## [2.7.4] — 2026-12-23

### Changed

- Clarify German labels for themes and content blocks, shorten English introductions and keep generated footer and theme labels in sync.

## [2.7.3] — 2026-12-22

- Solr results show a linked title and snippet without a separate URL line.

## [2.7.2] — 2026-12-13

- Shorten labels in the example content and explain the scope of automated colour contrast checks. Existing link targets are unchanged.
- Expose labelled search facets as named groups to assistive technology. Unlabelled cards keep their existing semantics.
- Buttons grow to fit translated labels in narrow cards and toolbars. Long headings wrap inside flex layouts, and wide funding logos shrink to fit their column. A browser test covers all three cases at 320 px.

## [2.7.1] — 2026-12-05

- Pagination dots keep a 24 × 24 px target. A site's unlayered `* { box-sizing: border-box }` reset beat the layered `content-box`, and a dot left inline inside its `<li>` ignored its size, so the hero slideshow's dots were 16 px (axe `target-size`). The dot is a 24 px block with the mark drawn by its padding; the small dot uses the same target. The `ul` of PaginationDots drops its list markers: the six small discs visitors saw on the hero slideshow were those markers, not the dots. The current dot grows by drawing a 12 px mark in its own box instead of `transform: scale(1.5)`, which covered a third of the next dot's target. One-letter segments of a small segmented control (the directory letter bar) are at least 24 px wide.
- The language label of a code block header holds 4.5:1. It is `--color-syntax-comment`, which no audited pair covered: 3.1:1 in chocolate, 3.8:1 in matcha (axe `color-contrast`). `audit-contrast.mjs` checks it on the syntax background, the card and the surface, and `build-contrast-overrides.mjs` corrects it in chocolate, matcha, frost, solar and retro.
- Links to Meta's repository point to `github.com/meta/astryx`; `facebook/astryx` redirects there. That includes the demo fixtures, the closing call to action, the theme overview, the build scripts and the source notes.
- The in-page navigation demos (anchor bar, outline rail, jump list) link to the sections of their own page. Their fixtures linked `#one` … `#seven`, which no element carried; they now name sibling elements as `{{element:<CType>}}`, which `astryx-typo3:site:seed --content` resolves to `#c<uid>` (the main landmark if the page lacks the element). A functional test checks every seeded in-page link.
- The hero-code demo and the install instructions register the three GitHub repositories before `composer require webconsulting/astryx-typo3:^2.7`; the bare line ("One install line is all this band needs") does not resolve, as nothing of it is on Packagist. The schema script is named by its path in a Composer project, `vendor/webconsulting/astryx-typo3/Build/Scripts/apply-schema.php`.
- `LICENSE` with the text of the GPL version 2.

## [2.7.0] — 2026-11-21

- Requires `praetorius/vite-asset-collector` `^2.0.1` (was `^1.18.4 || ^2.0.1`). A plain `<vite:asset entry="…"/>` changes the page head under 2.x: the theme CSS is added with priority, in front of the stylesheets a site adds through `page.includeCSS`, and every woff2 file it references is preloaded (48 font files on every page). The page layout and the element preview now add `Main.entry.css` with `<vite:asset.css priority="{false}"/>` and `<vite:asset.font preload="{false}"/>`, so the cascade and font loading stay exactly as they were with 1.x. These child ViewHelpers do not exist in 1.x, hence 2.x only.
- `ViteAssetUsageTest` requires both children on every CSS entry and keeps the deprecated embedding arguments out. `ViteAssetTagsTest` renders the real tags through the PageRenderer next to an `addCssFile()` probe (what `page.includeCSS` does) and checks that the theme stylesheet follows it and that no font is preloaded.
- Needs a Desiderio release that allows the collector 2.x (Desiderio 4.36.0 still requires `^1.18`).

## [2.6.3] — 2026-11-20

- `praetorius/vite-asset-collector` is allowed at `^1.18.4 || ^2.0.1`. Astryx uses only `<vite:asset entry="EXT:…"/>`, which both majors support unchanged. `ViteAssetUsageTest` keeps the templates on that shared tag, and `ViteAssetTagsTest` renders the layout's and the element preview's tags against a manifest under either major. Under 2.x the manifest must be keyed by the unresolved extension path, which `vite-plugin-typo3` 3.x writes; 2.x also adds the CSS with priority by default.
- The German theme overview: the generator writes its copy as `f:translate` calls backed by `themes.xlf` and `de.themes.xlf` (83 labels), and the Astryx seeder localizes pages through DataHandler so localized pages keep their backend layout and theme. A project that carried this as a Composer patch can drop it.

## [2.6.2] — 2026-11-05

- The home page explains the open-source model next to the plans: Care (we run your site), support hours, sponsored features and the Supporter, with the sentence "Desiderio is free with every release. Paid plans add our time." and webconsulting GmbH named as the seller. The FAQ answers "Who sends the invoice?" with links to its legal notice and terms.
- Every price on the page comes from Desiderio's `ShowcasePricing` (the single price source); `webconsulting/desiderio` is required at `^4.29`. `AstryxPricingTest` checks that no price is typed twice.
- `.github/FUNDING.yml` shows a "Sponsor" button on GitHub that leads to the How we earn page; GitHub Sponsors is prepared as a comment until the owner has enrolled.

## [2.6.1] — 2026-10-24

- Refresh the pinned Astryx release to 0.7.4 (commit 704757f), including the reviewed Butter, Matcha, Stone, Gothic and Y2K palettes. The 173 upstream components and 263 base tokens are unchanged.
- Regenerate the theme CSS and contrast overrides; all 2,350 colour pairs pass the expanded contrast audit. Correct accent ink on selected and neutral washes; the Butter component harness has zero axe findings across mobile/desktop, light/dark and RTL. Native drawer, timer and table-selection browser checks remain green.
- Build with Node 26.12.1 and npm 12.2.1, and resolve current Composer development tools against the actual supported PHP runtime.
- Keep PHP 8.4 and 8.5 CI coverage; remove a deprecated PHPUnit option and let the functional suite run within the CI job timeout.

## [2.6.0] — 2026-10-23

- Refresh the vendored Astryx inventory and static theme tokens from upstream 0.6.2 to 0.7.3 (commit ca439c8). All existing components and seven official themes remain available.
- Add Code, Timer, HStack, VStack, Drawer, DrawerHeader, DropdownMenuGroup and TableSelectionToolbar Fluid components; Heading was already available. The new components compose native HTML and the existing library.
- Keep the existing brand palette and responsive typography. Upstream spacing now uses rem with the same default pixel values, and five syntax-diff colours are added. React-specific and responsive adaptation APIs are not imported into this server-rendered adapter.
- Update the Fontsource families to 5.3.0 and browser/a11y tooling to Playwright 1.64.1 and axe 4.14.0.
- Rebuild theme CSS, font assets and the overview; all 2,250 theme colour pairs continue to satisfy the contrast audit. Rendered component semantics and native browser interaction checks cover the additions, including WCAG AA rules.
- Synchronize Composer/extension/documentation version metadata at 2.6.0 and declare TYPO3 14 package metadata.

## [2.5.0] - 2026-10-03

A top-down pass over the whole catalogue: the atoms, molecules and layouts
first, then all 250 content elements recomposed from them. Elements now only
compose Astryx components; their own stylesheets do layout and nothing else.

### Added

- **Slideshow** and **SlideshowSlide** molecules. The rotating backdrop hero
  is a real slideshow now: one view at a time with a fade, a pause/play
  control, dots that switch views without moving the page, and rotation
  that holds while the hero is hovered, focused, off screen or in a hidden
  tab, and never starts for visitors who ask for reduced motion.
- New components: **Logo** (muted, original and ink tones, four heights),
  **Rating** (partial stars from a value, right-to-left aware), **Stat**
  (value, unit, label and note in tabular figures), **Price** (amount,
  period and a former price with hidden "Regular price"/"Current price"
  labels), **TabPanel** and **PaginationItem** (the current page is a span
  with `aria-current`, not a dead button).
- New arguments, all optional:
  - SectionIntro: named slots `eyebrow`, `heading` and `lead`, plus
    `leadColor` and `align`.
  - Blockquote: `size`, `variant="plain"` and `marks="auto"`, which uses the
    page language's own quotation marks.
  - Icon `color`, Text `numeric="tabular"` and `as="code"`.
  - Card `as="li"`, and `featured` draws a ring.
  - Grid `gap` and `items="small"`, with a tablet step for fixed grids.
  - MetadataList `columns` 1–4, `dividers` and `size`.
  - List `marker="step"`, `columns`, `orientation` and `gap`.
  - ItemLabel `size`/`weight`, ItemDescription `truncate`.
  - FeatureIcon `size`.
  - Banner `density`, BannerTitle `size`.
  - Table cell `emphasis`.
  - CollapsibleGroup `dividers`, Collapsible `headingLevel`.
  - ProgressBar `size`.
  - CodeBlock and IconButton copy controls.
  - Carousel `statusLabel`.
  - Dialog `size` and `variant="media"`.
  - Section `dismissKey`, `elevation="floating"` and `surface="none"`.
  - Overlay `radius`.
  - The Stepper stylesheet, with horizontal and vertical connectors.
- Runtime (`astryx.js`):
  - the slideshow;
  - copy buttons;
  - carousel status announcements and arrows that keep focus when they switch off;
  - tabs that start from `aria-selected` or the URL hash, with vertical and right-to-left keys;
  - remembered dismissals;
  - dialogs that stop their video when closed;
  - a live value for the before/after compare slider.
- Fixtures can link pages of the showcase as `{{page:<slug>}}`. The site
  seeder turns that into a page link, so the catalogue no longer links to
  example.com or to the root page.
- `g:attribute` and `g:present` ViewHelpers. An optional attribute is printed
  only when it has a value.

### Changed

- All 250 elements are rebuilt from the components, in two rounds: first
  each group, then again once the components offered what the groups had
  built by hand. Most element stylesheets now only place things; a dozen
  elements need none. The demo copy is real, and the links go to real pages.
  English and German library content is updated.
- The quote carousel's description no longer promises dots, and the code
  block's no longer says it has no copy button.
- Fixture values the seeder must leave empty (`""` or a single space) stay
  empty instead of being filled with demo values.
- Element resets for media, `hr` and the focus ring moved to the first
  cascade layer. In the chrome layer they overrode component styles: Divider
  drew a double rule, icon toggles showed both glyphs, and focus rings lost
  their radius.
- Heading `type` sizes live in the theme layer. Display sizes grow fluidly
  from phone to desktop.
- Accent bands:
  - cards, popovers and banners on the band keep the page colours;
  - primary buttons invert;
  - tables get the page surface;
  - progress bars, feature icons and logos stay readable.
- Touch targets are at least 44 px under a coarse pointer: buttons, icon
  buttons, links in a list, tokens, tabs and pagination.

- List `size="sm"`. A List item reached by its fragment (a footnote, a
  step) gets an accent outline.
- The accent-band inversion of the primary button is restated in the theme
  layer, so a theme's own button rule cannot undo it.

### Fixed

- Components no longer print empty attributes (`aria-label=""`,
  `tabindex=""`, `aria-current=""`, `data-cols=""`, `rel=""`).
- An empty-looking slot (only whitespace, or an `f:if` that renders nothing)
  no longer leaves an empty wrapper, for example an empty `figcaption`.
- A TextInput placed directly in an InputGroup keeps its border, padding and
  background. The search, docs and sign-up heroes showed only a placeholder
  next to the button. The button keeps its width, and on touch screens the
  whole row is 44 px tall.
- Stat shows a figure of "0". Without a label it renders as a paragraph,
  not as a `dd` without its `dt`.
- The primary button on an accent band is readable in the y2k theme (it was
  1.5:1).
- Banner's close button is a 44 px target on touch screens.
- Wordmarks wider than 5:1 line up with the text edge.
- A horizontal MetadataList drops its dividers below 480 px, where the row
  wraps.
- Item ignored a Link field passed as `parameter`, so those rows linked
  nowhere.
- ProgressBar's fill was an inline span, so every bar showed an empty track.
- Grids with a two-value gap fell back to one column.
- The carousel arrows showed without the runtime and on phones.
- Contrast:
  - secondary text on muted bands now meets AA in every theme;
  - status colours have a readable ink (`--g-ink-success`, `-warning`,
    `-error`) in the themes whose status colour is a pale fill (y2k, matcha,
    chocolate, retro);
  - the audit checks 2,250 pairs.
- The search results pagination marks the current page with a span
  instead of a dead button.

## [2.4.0] - 2026-09-28

### Added

- Forms with powermail_cond conditions start in their final state: where
  powermail_cond is active, the form renders the conditions' starting
  state with the page, so a field a condition hides is never visible
  first and no request goes to the condition endpoint on load.

### Fixed

- A condition can hide the submit button on the last step of a
  multi-step form; the button had no wrapper for powermail_cond to hide.

## [2.3.5] - 2026-09-27

### Fixed

- A multi-step Powermail form renders one submit button, on its last
  step. A submit field on an earlier page rendered as a real submit
  button next to Next and sent the whole form from that step.

## [2.3.4] - 2026-09-27

### Changed

- Astryx and Desiderio stay free with every release. Studio, Agency and
  Partner are yearly support plans: guaranteed answers, the maintenance
  promise and onboarding. The pricing block no longer offers paid early
  access.

## [2.3.3] - 2026-09-27

### Changed

- The pricing block of the showcase shows the new plans, the same as
  Desiderio's: Community €0, Studio €590, Agency €1,990 and Partner €4,900 a
  year, and one plan covers Astryx and Desiderio. The Pro plan, the old
  Agency price and the installation service are gone.

## [2.3.2] - 2026-09-27

### Fixed

- The help text of the page theme field no longer says "one of the seven
  Astryx themes": the field offers all 25, and the text now just says "an
  Astryx theme" (English and German).

## [2.3.1] - 2026-09-26

### Fixed

- The picture credits footer in the element library no longer names the CMS
  (library demo content never names the product); the licence row for the
  content management system is gone in English and German.

## [2.3.0] - 2026-09-25

### Changed

- **Contact data is webconsulting's own.** Every footer, contact and
  conversion element that gives an address, phone number, email, office hours
  or register data now uses the details published on
  webconsulting.at/impressum: webconsulting business services gmbh,
  Johann Nepomuk Berger-Straße 7/2/14, 7210 Mattersburg (headquarters) and
  Ungargasse 64-66/3/404, 1030 Vienna, +43 2626 20156 (the only number, also
  for Vienna), office@webconsulting.at, careers@ and press@, office hours
  Monday to Thursday 8:00–18:00 and Friday 8:00–16:00. This covers the demo
  site's footer on every page and page 1305, and the element library in
  English and German: footer contact block, address card, contact person,
  hotline band, opening hours, office list, imprint summary, utility columns,
  legal links, copyright bar, credits, social row, accessibility note,
  questions band, the conversion contact options, band, person and callback,
  contact person and office people. The made-up numbers and addresses of
  Falkensteg, Aichbrunn and their branches, the 0800 breakdown line and the
  example.org addresses are gone, and so are the response times and 24/7
  promises that went with them. Office lists name the two real offices.
- The imprint page gives the full imprint of webconsulting business services
  gmbh (register, VAT ID, managing director, supervisory authority, § 25
  MedienG) instead of a placeholder.
- Person elements that give contact data show DI(FH) Kurt Dirnbauer, the
  managing director, with the webconsulting logo mark instead of a portrait
  (new `lib-logo-webconsulting-*.svg`).

## [2.2.1] - 2026-09-24

### Changed

- The extension and module icons follow the TYPO3 v14 line style.

## [2.2.0] - 2026-09-23

### Added

- **Core content elements and form plugins in Astryx markup.** On an Astryx
  site, TYPO3's own content types (text, text & media, text & images, image,
  header, bullets, table, uploads, div, html, shortcut, all menus) and the
  Solr, Powermail, Form Framework and felogin plugins used to come through
  Desiderio's templates: Desiderio components and Tailwind classes the Astryx
  site does not load. Astryx now ships its own templates for all of them,
  built from its atoms, molecules, organisms and layouts and styled by Astryx
  CSS only (`Resources/Private/ClassicContent`, `Resources/Private/Extensions`,
  `Configuration/Yaml/AstryxFormSetup.yaml`). Powermail's TypoScript is an
  optional dependency of the set.
- The missing demo images: Auracher and Falkensteg wordmarks, a real QR code,
  the week-planner screen, the back-office before/after pair and the
  anniversary group photo (`Build/Data/image-prompts.json`).
- `Build/Data/portrait-map.md`: one portrait per named person, used
  consistently across all demo content.

### Changed

- **All demo copy rewritten** in plain British English (`fixture.json`,
  `library.json`, site text, theme descriptions with a "Best for" line), and
  `library.de.json` is the German version of it for every element, with
  formal "Sie".
- Names match their portraits and photos match their captions.
- Logos, signatures and QR codes flip to light ink on dark schemes and on the
  Gothic theme.

### Fixed

- Reseeding replaces Astryx elements instead of adding copies.
- Linked headings keep the heading colour.
- The data status list drew the icon name into the class attribute; it now
  renders the glyph with the Icon atom.

## [2.1.1] - 2026-09-19

### Fixed

- **One `h1` per page again.** Thirty content elements rendered their headline
  as an `h1`, so a start page emitted two: its own screen-reader `h1` with the
  page title, and the hero's. Every element now heads its band with an `h2`, as
  Desiderio's do and as `PageHeader`, `PageTitle` and `ErrorMessage` have each
  claimed in their own comments since 2.0.
- **`Atom/Heading`'s `type` argument does something.** It has promised since
  2.0 that `level` decides the outline and `type` decides only the size, and
  the stylesheet never implemented the second half — which is why making a
  heading *look* like an `h1` meant making it one. `.astryx-heading[data-type]`
  now carries `heading-1`…`heading-6` and `display-1`…`display-3`, after the
  `data-level` rules and at equal specificity, so a size wins where one is
  chosen and the level stays in charge where none is. The thirty elements are
  `level="2" type="heading-1"`: same pixels, honest outline.
- The themes page emitted two `h1`s for the same reason — its own
  screen-reader one and the overview partial's.

### Added

- `npm run check:upstream` (`Build/Scripts/check-astryx-upstream.mjs`) compares
  the pin in `THIRD_PARTY_NOTICES.md` with the newest upstream release tag and
  with npm's `latest` dist-tag, and exits non-zero when either is ahead.
  Deliberately not a test: it reaches the network. The pin stays at **v0.6.2**,
  which both sources still report as the newest release.
- Two rules in `AtomicDesignConformanceTest`: a page template renders exactly
  one `h1`, counted through the partials, layouts and components it pulls in;
  and no content element renders one at all. `RenderOneElementPerGroupTest`
  asserts the same of the *rendered* markup, so a heading that reaches `h1`
  through a component's own switch is caught too.
- `Documentation/Developer/UpstreamSync.rst` records that the pin follows
  released tags only, and the three commands that tell a contract change on
  upstream `main` apart from React behaviour.

## [2.1.0] - 2026-09-19

A behaviour-preserving release: the component library now covers upstream
Astryx, the vendored data moves to v0.6.2, and three defects the 2.0 migration
left behind are fixed. Nothing an editor does changes.

### Changed

- **Astryx v0.6.2 tokens, themes and inventory.** The vendored payload moves
  from v0.6.0 (commit `1e63a51`) to v0.6.2 (commit `bc93547`). Upstream
  hyphenated three class names in that release and this extension follows:
  `.astryx-statusdot` is `.astryx-status-dot`, `.astryx-progressbar*` is
  `.astryx-progress-bar*`, and `.astryx-textarea*` is `.astryx-text-area*`. **A
  site stylesheet naming any of the old spellings must be updated.** One
  component was added upstream, `ScrollableArea`. The comparison is in
  [Build/Reports/astryx-0.6.0-to-0.6.2.md](Build/Reports/astryx-0.6.0-to-0.6.2.md).
- **189 Fluid components, up from 91.** 159 of upstream's 164 components render
  through one. The five that do not — `Theme`, `MediaTheme`, `LinkProvider`,
  `InternationalizationProvider` and `AppShell` — are React context providers
  that render no DOM, and each is recorded with the reason in
  `Build/Data/component-map.json`. A sixth appearing unrecorded fails the sync.
- **`Build/Data/component-contract.json` and `Build/Data/component-map.json` are
  generated** by `Build/Scripts/sync-component-contract.mjs`, the first step of
  `npm run build`. Editing either by hand now only produces a diff CI rejects.
- `phpunit/phpunit` moves to `^12.4 || ^13.0`.

### Added

- 98 components: the whole form and choice-control family, the table parts,
  `TopNav`, `SideNav`, `MobileNav` and their rows, the dropdown-menu family,
  `AlertDialog`, `Lightbox`, `Toast` and its viewport, `BottomSheet`,
  `HoverCard`, `Typeahead`, the command palette, the chat kit, `TreeListItem`,
  `ScrollableArea`, `GridSpan` and `Markdown`. Where a behaviour cannot be
  server-rendered, the component renders the correct static markup and says so
  in its comment rather than shipping a control that does nothing.
- `Documentation/` gains Installation, Configuration, Usage and Changelog
  chapters.

### Fixed

- **The typeahead had been rendering unstyled since 2.0.** `astryx.js` built
  each suggestion row as `astryx-item compact interactive` and toggled
  `is-active`; the stylesheet has read `data-density`, `data-interactive` and
  `data-state` since the 2.0 migration, which only touched CSS and Fluid.
- **The pagination element ignored its compact setting**, passing `sm`/`md` as a
  class rather than as Button's `size`. Its two arrows are IconButtons now,
  which already spell their direction the way the stylesheet reads it.
- **`conversion-offer-dismissible`'s corner card** keyed on `.surface`,
  `.muted` and `.accent`, which Section renders as `data-surface`.
- 150 selectors across the component stylesheets still used the 1.x bare
  modifier form, all of them in components that had CSS but no Fluid component,
  so nothing rendered them and nothing noticed.
- An attached `FieldStatus` pulled `--spacing-1-5` to close a seam the field
  opens with `--spacing-1`, leaving a 14px padding on no step of the scale.
- **Accessibility, from a design review of all 271 element previews** at 390,
  768 and 1440 in light and dark with axe on every page. It reported 426 axe
  nodes and 490 computed-style findings across this extension's elements; it
  now reports one of each, both explained below.
  - 83 orphaned `<dt>`/`<dd>` and 83 orphaned `<li>`: seven metric bands and
    thirteen card grids composed `Layout/Grid`, which renders a `<div>`, so the
    `<dl>` or `<ul>` around them had quietly disappeared. Grid gained an
    `as="dl"` case beside `as="ul"` and `as="ol"`, and every caller passes one.
  - Fifteen heading-order skips, a logo whose `alt` repeated the caption beside
    it, a struck-through time at 2.79:1, an empty `<th>`, and a row of 8px
    carousel dots under the 24px target size.
  - `Molecule/Table` and `Molecule/CodeBlock` wrapped their overflow in a
    `<div>` of their own. Both compose `Layout/ScrollableArea` now, which is a
    tab stop with a name — a scroll container a keyboard cannot reach hides the
    columns and the long lines it scrolls to. `.astryx-table-wrap` and
    `.astryx-codeblock-scroll` are removed; a site stylesheet naming either must
    select `.astryx-scrollable-area` instead.
- **Rich-text rhythm is the design system's decision now.** A paragraph an
  editor writes carried the browser's `margin: 1em`, which is 14px on a 14px
  body — a value on no step of the spacing scale, and 458 of the findings
  above. Paragraphs, lists, quotes and figures are `--spacing-3` in the reset
  layer; headings are `--spacing-8` above and `--spacing-3` below in the prose
  rules. A table pasted into rich text gets the theme's cell padding rather
  than the user agent's 1px.
- The element library's demo records are reachable again: the seeded
  collections were empty, so every element built from a collection rendered its
  heading and an empty band. Re-run
  `desiderio:library:seed --parent=<root uid> --hosts=astryx_typo3,core`.

### Removed

- `Build/Scripts/refactor-templates-to-components.php` and
  `Build/Scripts/migrate-component-css.mjs`, the two 2.0 migration codemods —
  921 lines with nothing left to rewrite. What they enforced is enforced
  directly: no stylesheet may contain `.astryx-x.foo`, and no template may write
  a class outside `astryx-` and `g-`. `npm run audit:css` went with them.
- Dead CSS for a syntax highlighter nobody ships, a drawn slider that needs a
  drag script, a character counter that is wrong the moment someone types, and
  pre-component spellings of rows `Molecule/Item` now renders. The build's
  tree-shake dropped 254 selectors on every run before this release and now
  drops none.

## [2.0.0] - 2026-09-13

A breaking release. Templates compose Fluid components instead of applying CSS
classes, the modifier vocabulary moves from bare classes to data attributes, the
vendored Astryx data is refreshed to upstream v0.6.0, and the rendering engine
requirement rises to Desiderio 4.1.

### Breaking

- **Templates compose components.** All 250 element templates, the 7 page
  templates, the 6 partials and the 16 Solr templates now render
  `<a:layout.section>`, `<a:atom.button>` and so on, through the component
  collection registered under the `a` namespace. A template that applied an
  `astryx-*` class directly no longer does, and the test suite fails if one
  starts again. Anything overriding a template from a site package has to be
  rewritten against the components.
- **Bare modifier classes are gone.** `class="astryx-button primary lg"` is
  `<a:atom.button variant="primary" size="lg">`, which renders
  `data-variant="primary" data-size="lg"`. Every component stylesheet, page
  stylesheet and element stylesheet was migrated with it — 363 selectors in 123
  files. This follows Astryx itself, which removed bare prop and state classes
  at v0.6.0. A site stylesheet selecting `.astryx-card.flat` must now select
  `.astryx-card[data-variant="flat"]`.
- **Astryx v0.6.0 tokens and themes.** The vendored payload moves from v0.3.0
  (commit `82d4dab`) to v0.6.0 (commit `1e63a51`). `--transition-fast` and
  `--transition-normal` are removed — they were never upstream — and
  `--border-width` and the four `--focus-outline-*` tokens are added.
  `--color-syntax-punctuation` now resolves to `--color-text-secondary`. The
  full comparison is in
  [Build/Reports/astryx-0.3.0-to-0.6.0.md](Build/Reports/astryx-0.3.0-to-0.6.0.md).
- **Requires `webconsulting/desiderio` ^4.1** and `typo3/cms-*` ^14.3.7.
- `scripts/audit-content-elements.php` is gone. Its rules are
  `Tests/Unit/ContentElementAuditTest.php`, and CI runs them.
- The root `phpunit.xml.dist` is replaced by `Build/phpunit/UnitTests.xml` and
  `Build/phpunit/FunctionalTests.xml`.

### Added

- **89 Fluid components** in four layers — 6 Layout, 22 Atom, 53 Molecule,
  8 Organism — each declaring every attribute it accepts with `<f:argument>`
  and rendering exactly one root class.
- `Build/Data/component-contract.json`, the modifier vocabulary, read by the
  codemod, the CSS migration, the tree-shake and the conformance test, so the
  mapping is stated once. `Build/Data/component-map.json` maps all 50 Astryx
  components the element matrix names onto the Fluid components.
- `Build/Scripts/fetch-astryx-manifest.mjs --tag vX.Y.Z` and
  `diff-astryx-manifest.mjs`, which harvest the upstream manifest from a release
  and report what changed between two of them.
- `Build/Scripts/refactor-templates-to-components.php`, the tag-aware codemod
  that performed the template migration, with `--dry-run`, `--only`, `--group`
  and per-pass control.
- `Build/Scripts/design-review.mjs`, a Playwright review over 390/768/1440 in
  light and dark: screenshots, axe, and computed-style probes for the type
  scale, spacing, radii, focus, hover and active affordances, reduced motion and
  RTL. Runs against a live site with `--base-url`, or against a static component
  harness with `--harness`.
- `Build/Scripts/migrate-component-css.mjs`, which performed the class-to-
  attribute CSS migration and gates against a regression with `--check`.
- `Tests/Unit/AtomicDesignConformanceTest.php` and the functional tests
  `ComponentRenderingTest` and `RenderOneElementPerGroupTest`.
- PHPStan at level 8 with no baseline, php-cs-fixer, and a CI workflow running
  lint, cgl, phpstan, unit (8.4 and 8.5), functional (MariaDB 10.11), the
  frontend build and the catalog check.
- An RST documentation set under `Documentation/`, replacing the two Markdown
  files.

### Changed

- Theme provenance is recorded and verified. All seven official themes still
  ship upstream at v0.6.0 and are stamped `upstream@v0.6.0` with their package
  name; the eighteen seeds are stamped `webconsulting`. The theme builder fails
  if a theme claims upstream provenance the vendored payload does not support.
- One global answer to `prefers-reduced-motion`, emitted outside every cascade
  layer so it needs no `!important`. It replaces nine per-partial guards, one of
  which had been forgotten — 704 elements kept their transition.
- The contrast audit gained the link-on-card and link-on-muted pairs: 1,600
  pairs across 25 themes and both colour schemes, with no failure.
- `astryx-icon-button` carries its own shape, hover, press and focus ring. It
  used to borrow them from `astryx-button` on the same element, which a
  one-root-class component cannot do.
- `astryx-components.css` is tree-shaken against what is actually rendered:
  115.6 kB to 79.6 kB, 255 selectors removed.

### Fixed

- `.astryx-link` and `.astryx-clickable-card` gained an `:active` state. On a
  touch screen the hover state never happens, so a card-sized tap target gave no
  feedback at all.
- A link inside any of the fifteen tinted card variants, inside a banner, or
  inside a tooltip kept `--color-text-accent` — blue type on a yellow callout,
  and near-black on black in a tooltip, at 1.21:1. Those surfaces decide the
  colour now.
- Both arrow carousels rendered empty buttons with no
  `data-g-carousel-prev`/`-next`, so the arrows did nothing. Three accordions
  rendered an empty `<summary>`. `MetadataListItem` nested a `<dt>`/`<dd>` pair
  inside another on all ten call sites. `Dialog` and `Item` each wrote one ARIA
  attribute twice, so a titled dialog had no accessible name.
- 866 selectors across 223 element stylesheets stopped matching when the section
  stopped wearing the editor's tone as a class. They select `[data-surface="…"]`
  now.
- `.astryx-link`'s colour transition survived `prefers-reduced-motion: reduce`,
  along with 703 other elements.
- README comment lines inside fenced code blocks no longer read as headings in
  renderers that do not track fences.

## [1.0.2] - 2026-08-28

### Fixed

- Keep structural page fields, including `is_siteroot`, synchronized on German
  page overlays so EXT:solr can resolve multilingual rootlines.
- Make translation seeding idempotent after concurrent runs by retaining the
  oldest managed overlay and soft-deleting duplicate overlay records.

## [1.0.1] - 2026-08-06

### Fixed

- Added the official `Configuration/ViteEntrypoints.json` declaration required
  by `vite-plugin-typo3`, so project builds discover both Astryx entries.

## [1.0.0] - 2026-08-06

### Added

- Initial independent Astryx for TYPO3 release with 250 server-rendered
  Content Blocks, 25 themes and the pinned upstream Astryx v0.3.0 data.
