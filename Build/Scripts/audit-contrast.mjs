#!/usr/bin/env node
/**
 * Measure every theme against the contrast requirements of WCAG 2.2 AA.
 *
 * Twenty-five themes × two colour schemes is fifty palettes, and a person
 * cannot hold fifty palettes in their head — so the pairs that have to pass are
 * listed once here and checked arithmetically.
 *
 * What this can and cannot tell you:
 *
 *   1.4.3 Contrast (Minimum) — text 4.5:1, large text 3:1. Checked.
 *   1.4.11 Non-text Contrast — UI boundaries, focus rings, meaningful
 *          graphics 3:1 against what sits behind them. Checked.
 *   1.4.1 Use of Colour, 2.4.7 Focus Visible, 2.4.11 Focus Not Obscured —
 *          structural, not arithmetic. NOT checked here; they are reviewed in
 *          the templates.
 *
 * Translucent tokens are composited over the surface they sit on before being
 * measured, because that is what a reader's eye receives. Measuring the raw
 * rgba() would flatter every muted background in the catalog.
 *
 *   node Build/Scripts/audit-contrast.mjs           report, exit 1 on any AA failure
 *   node Build/Scripts/audit-contrast.mjs --all     also list the passes
 */

import * as fs from 'node:fs';

import {
  THEMES, HUES, THEME_CSS, OVERRIDE_CSS,
  composite, contrast,
  loadTokens, makeExpressionResolver, rulePairs, pairsFor, cssRules, NESTED_THEME_BOUNDARY,
} from './lib/theme-tokens.mjs';

const showAll = process.argv.includes('--all');

// The corrections are part of what ships, so the audit reads them too:
// measuring the generated theme alone would report a state the site never has.
const {resolve, tokens} = loadTokens({withOverrides: true});
const resolveExpr = makeExpressionResolver(tokens);

// ------------------------------------------------------------- the pairs

/**
 * Every pair the interface actually puts on screen.
 *
 * `min` is the ratio WCAG 2.2 AA requires for that role: 4.5 for body text,
 * 3 for large text and for non-text boundaries.
 */
function pairs(scheme) {
  const list = [
    ['body text', '--color-text-primary', '--color-background-body', 4.5],
    ['body text on surface', '--color-text-primary', '--color-background-surface', 4.5],
    ['body text on card', '--color-text-primary', '--color-background-card', 4.5],
    ['body text on muted', '--color-text-primary', '--color-background-muted', 4.5],
    ['secondary text', '--color-text-secondary', '--color-background-body', 4.5],
    ['secondary text on surface', '--color-text-secondary', '--color-background-surface', 4.5],
    ['secondary text on card', '--color-text-secondary', '--color-background-card', 4.5],
    // Muted bands carry secondary text too (leads, captions, meta lines).
    ['secondary text on muted', '--color-text-secondary', '--color-background-muted', 4.5],
    // --color-neutral is a translucent wash, so what a label on it actually
    // resolves to depends on the surface underneath. This audit measures token
    // pairs and cannot composite; the segmented control therefore writes its
    // labels in --color-text-primary rather than relying on a number this file
    // is not able to check. A design review of real pages is what found it.
    ['link text', '--color-text-accent', '--color-background-body', 4.5],
    ['link text on surface', '--color-text-accent', '--color-background-surface', 4.5],
    // A link inside a card is ordinary: every teaser in the catalog has one.
    ['link text on card', '--color-text-accent', '--color-background-card', 4.5],
    ['link text on muted', '--color-text-accent', '--color-background-muted', 4.5],
    ['link text on selected', '--color-text-accent', '--color-accent-muted', 4.5],
    ['link text on neutral wash', '--color-text-accent', '--color-neutral', 4.5],
    ['primary button label', '--color-on-accent', '--color-accent', 4.5],
    // A section with tone=accent redefines the text tokens to
    // --color-on-accent (00-primitives.css), so all of its copy — heading
    // included — resolves to this pair. The heading used to keep
    // --color-text-primary and vanish into the band.
    ['text on an accent band', '--color-on-accent', '--color-accent', 4.5],
    ['popover text', '--color-text-primary', '--color-background-popover', 4.5],
    // The language label in a code block header (06-data.css) is the syntax
    // comment colour on the block's own background, and on the card or surface
    // a `section` block sits on without one. A crawl of the lab's sites on 2026-12-05 found
    // it at 3.4:1 in chocolate and matcha, because no pair here covered it.
    ['code block label', '--color-syntax-comment', '--color-syntax-background', 4.5],
    ['code block label on card', '--color-syntax-comment', '--color-background-card', 4.5],
    ['code block label on surface', '--color-syntax-comment', '--color-background-surface', 4.5],

    // Every pair below is one a stylesheet actually declares. The toast paints
    // --color-background-surface on the inverted surface (08-overlay.css), and
    // the field status messages paint the hue TEXT token on the status tint
    // (05-forms.css) — not the bare --color-success/warning/error, which the
    // themes deliberately set equal to their own tint in several palettes and
    // which nothing renders as text.
    ['toast text', '--color-background-surface', '--color-background-inverted', 4.5],
    // The error toast (on-error on error-inverted) is measured as a rule pair
    // below, with its rule-level correction.
    ['field success message', '--color-text-green', '--color-background-green', 4.5],
    ['field warning message', '--color-text-yellow', '--color-background-yellow', 4.5],
    ['field error message', '--color-text-red', '--color-background-red', 4.5],

    // 1.4.11: a boundary or a focus ring is a graphical object, not text.
    ['focus ring on page', '--color-accent', '--color-background-body', 3],
    ['focus ring on surface', '--color-accent', '--color-background-surface', 3],
    ['icon on page', '--color-icon-primary', '--color-background-body', 3],
    ['secondary icon', '--color-icon-secondary', '--color-background-body', 3],
  ];

  // Status ink: Icon and Text `color="success|warning|error"` read
  // var(--g-ink-*, var(--color-*)) — the corrected ink where the theme has
  // one, the status colour itself where it does not. Held to the text
  // threshold, because Text uses it for words.
  for (const status of ['success', 'warning', 'error']) {
    for (const [where, surface] of [['page', 'body'], ['surface', 'surface'], ['card', 'card'], ['muted', 'muted']]) {
      list.push([`${status} ink on ${where}`, [`--g-ink-${status}`, `--color-${status}`], `--color-background-${surface}`, 4.5]);
    }
  }

  // Badges: each hue's text on its own background. Nine per theme, and they are
  // the most likely place for a palette to slip.
  for (const hue of HUES) {
    list.push([`${hue} badge`, `--color-text-${hue}`, `--color-background-${hue}`, 4.5]);
  }

  return list;
}

// ------------------------------------------------------------------- run

const findings = [];
const passes = [];
let checked = 0;

for (const theme of THEMES) {
  for (const scheme of ['light', 'dark']) {
    // Everything translucent is composited onto the page canvas, which is what
    // sits behind a surface in practice.
    const canvas = resolve(theme, '--color-background-body', scheme) ?? [255, 255, 255, 1];

    for (const [role, fgToken, bgToken, min] of pairs(scheme)) {
      // A list is a var() with fallbacks: the first token the theme declares.
      const rawFg = [fgToken].flat().map(t => resolve(theme, t, scheme)).find(Boolean) ?? null;
      const rawBg = resolve(theme, bgToken, scheme);
      if (!rawFg || !rawBg) continue;

      const bg = composite(rawBg, canvas);
      const fg = composite(rawFg, bg);
      const ratio = contrast(fg, bg);
      checked++;

      const record = {theme, scheme, role, ratio: Math.round(ratio * 100) / 100, min};
      if (ratio + 0.005 < min) findings.push(record);
      else passes.push(record);
    }
  }
}

// ------------------------------------------------- the rules' own pairs

/*
 * The hand-written list above names the token pairs; the stylesheets also
 * declare pairs of their own, rule by rule: every badge, button, toast and key
 * cap that paints a colour on a background of its own, including the per-theme
 * rules Astryx compiles into astryx-theme.css. The list never covered those,
 * and that is where the failures were: the error badge at 2.6:1 in nineteen
 * dark themes, the destructive button, the info badge. They are read from the
 * shipped CSS (lib/theme-tokens.mjs, rulePairs()), so a rule added upstream is
 * measured without anyone adding it here. A rule-level correction in
 * 07-contrast-overrides.css replaces the rule's colour for its theme.
 */
const ruleColour = new Map();
for (const rule of cssRules(fs.readFileSync(OVERRIDE_CSS, 'utf8'))) {
  if (!rule.decls.color) continue;
  for (const selector of rule.selectors) {
    const m = selector.match(/^\[data-astryx-theme="([a-z0-9-]+)"\]\s+([\s\S]+)$/);
    if (m) ruleColour.set(`${m[1]}|${m[2].replace(NESTED_THEME_BOUNDARY, '').trim()}`, rule.decls.color);
  }
}
const RULES = rulePairs();
let ruleChecked = 0;
for (const theme of THEMES) {
  for (const scheme of ['light', 'dark']) {
    const canvas = resolve(theme, '--color-background-body', scheme) ?? [255, 255, 255, 1];
    for (const pair of pairsFor(theme, RULES)) {
      const fgExpr = ruleColour.get(`${theme}|${pair.selector}`) ?? pair.fg;
      const rawFg = resolveExpr(theme, fgExpr, scheme);
      const rawBg = resolveExpr(theme, pair.bg, scheme);
      if (!rawFg || !rawBg) continue;
      const bg = composite(rawBg, canvas);
      const fg = composite(rawFg, bg);
      const ratio = contrast(fg, bg);
      checked++;
      ruleChecked++;
      const record = {theme, scheme, role: `${pair.selector} (${pair.file})`, ratio: Math.round(ratio * 100) / 100, min: pair.min};
      if (ratio + 0.005 < pair.min) findings.push(record);
      else passes.push(record);
    }
  }
}

/*
 * A theme's rules must stop at a nested theme, or the pairs measured here are
 * not the pairs on screen: the theme overview nests every theme inside the
 * site's, and without the boundary the site theme's badge rule painted
 * neutral's fill under chocolate's label (4.27:1). build-astryx-theme.mjs adds
 * the boundary; this fails when a rule comes out without it.
 */
const unbounded = [];
for (const rule of cssRules(fs.readFileSync(THEME_CSS, 'utf8'))) {
  for (const selector of rule.selectors) {
    if (/^\[data-astryx-theme="[a-z0-9-]+"\]\s+\S/.test(selector) && !NESTED_THEME_BOUNDARY.test(selector)) {
      unbounded.push(selector);
    }
  }
}
if (unbounded.length > 0) {
  console.log(`${unbounded.length} theme rule(s) without the nested-theme boundary, e.g. ${unbounded[0]}`);
  findings.push({theme: '-', scheme: '-', role: 'nested-theme boundary missing', ratio: 0, min: 0});
}

console.log(`Rule pairs read from the stylesheets: ${RULES.length} (${ruleChecked} measured across themes and schemes).`);
console.log(`Checked ${checked} colour pairs across ${THEMES.length} themes × 2 schemes.\n`);

if (showAll) {
  for (const p of passes) {
    console.log(`  ok    ${p.theme.padEnd(10)} ${p.scheme.padEnd(5)} ${p.role.padEnd(26)} ${p.ratio}:1 (needs ${p.min})`);
  }
  console.log('');
}

if (findings.length === 0) {
  console.log('No contrast failures against WCAG 2.2 AA.');
  process.exit(0);
}

const byTheme = {};
for (const f of findings) {
  (byTheme[`${f.theme} ${f.scheme}`] ??= []).push(f);
}

for (const [key, items] of Object.entries(byTheme)) {
  console.log(`${key}`);
  for (const f of items.sort((a, b) => a.ratio - b.ratio)) {
    console.log(`  FAIL  ${f.role.padEnd(26)} ${String(f.ratio).padStart(5)}:1  needs ${f.min}:1`);
  }
  console.log('');
}

console.log(`${findings.length} failure(s) of ${checked} pairs.`);
process.exit(1);
