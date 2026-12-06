#!/usr/bin/env node
/**
 * Raise the few token values that miss WCAG 2.2 AA, and only those.
 *
 * Astryx's palettes are close to AA and a handful of pairs sit just under it.
 * Those are upstream's choices, and for a theme sold into public-sector and
 * corporate TYPO3 they are not choices we can pass on.
 *
 * This moves ONLY the failing foreground token, by the smallest step that
 * reaches the threshold on every surface it is read on, so the theme keeps its
 * hue and its character. Nothing that already passes is touched.
 *
 * Colour parsing is shared with the audit (lib/theme-tokens.mjs) so the two
 * cannot disagree about what a token resolves to — they did once, and the
 * corrections that came out of it were nonsense.
 *
 *   node Build/Scripts/build-contrast-overrides.mjs
 */

import * as fs from 'node:fs';

import {
  THEMES,
  OVERRIDE_CSS,
  composite, contrast, parseColor, toHex,
  loadTokens, makeExpressionResolver, rulePairs, pairsFor, leadingToken,
} from './lib/theme-tokens.mjs';

const TARGET = 4.5;

/** The four surfaces running text sits on. */
const SURFACES = ['--color-background-body', '--color-background-surface', '--color-background-card', '--color-background-muted'];

/**
 * The token to correct, and EVERY background it is read against.
 *
 * The background list is not a guess — it is what the stylesheets declare, and
 * audit-contrast.mjs checks the same pairs. A token read on two surfaces
 * (--color-text-red is a badge label and a field error message) gets one value
 * that clears the threshold on both, because CSS gives us one value.
 */
const CORRECT = [
  // Links and selected labels also sit on the neutral and accent washes.
  // Correct ink only: --color-accent remains the original fill/focus colour.
  {token: '--color-text-accent', on: [...SURFACES, '--color-accent-muted', '--color-neutral']},
  {token: '--color-text-secondary', on: ['--color-background-body', '--color-background-surface', '--color-background-card', '--color-background-muted']},

  // Badge labels; three of the hues double as field status messages, which sit
  // on the same hue tint (see 05-forms.css) rather than on --color-*-muted.
  {token: '--color-text-red', on: ['--color-background-red']},
  {token: '--color-text-yellow', on: ['--color-background-yellow']},
  {token: '--color-text-green', on: ['--color-background-green']},
  {token: '--color-text-orange', on: ['--color-background-orange']},
  {token: '--color-text-teal', on: ['--color-background-teal']},
  {token: '--color-text-cyan', on: ['--color-background-cyan']},
  {token: '--color-text-blue', on: ['--color-background-blue']},
  {token: '--color-text-purple', on: ['--color-background-purple']},
  {token: '--color-text-pink', on: ['--color-background-pink']},

  // The language label in a code block header: on the block's own syntax
  // background, or on the card or surface a `section` block sits on.
  {token: '--color-syntax-comment', on: ['--color-syntax-background', '--color-background-card', '--color-background-surface']},

  // The error toast is a rule pair (.astryx-toast[data-status="error"], read
  // from 08-overlay.css with the badges and the destructive button): listing
  // it here alone is how --color-on-error once went white for the toast and
  // took the error badge of nineteen dark themes down to 2.6:1.

  // Status colours drawn as ink: a tick, a cross or a status word on the page
  // (Icon and Text `color="success|warning|error"`). Several palettes set
  // --color-success/-warning/-error to a pale tint meant as a FILL (y2k light:
  // 1.04:1 on its own page), so the token itself cannot change without
  // breaking the fills and their labels. `as` writes the corrected value to a
  // separate --g-ink-* token instead, read as
  // `var(--g-ink-success, var(--color-success))`, and only for the themes
  // that need it.
  {token: '--color-success', as: '--g-ink-success', on: SURFACES},
  {token: '--color-warning', as: '--g-ink-warning', on: SURFACES},
  {token: '--color-error', as: '--g-ink-error', on: SURFACES},
];

// Measure the upstream palette, never our own previous output: that keeps
// re-running this idempotent instead of correcting the corrections.
const {side, resolve} = loadTokens({withOverrides: false});

/**
 * Walk the colour toward black or white until it clears the threshold.
 *
 * Both directions are tried and the shorter walk wins: guessing from the
 * background's luminance is right for body text on a page, but a mid-tone
 * badge tint can be reached from either side, and the shorter walk is the one
 * that changes the theme least.
 */
function correct(fg, backgrounds, mins = backgrounds.map(() => TARGET)) {
  const clears = c => backgrounds.every((bg, i) => contrast(c, bg) >= mins[i]);

  const walk = toward => {
    for (let step = 0; step <= 100; step++) {
      const k = step / 100;
      // Round to the 8-bit value that will actually be written as hex before
      // testing it: checking the float and shipping the rounded colour is how
      // a "4.51:1" correction lands on the page measuring 4.48:1.
      const moved = (toward === 'black'
        ? fg.map(c => c * (1 - k))
        : fg.map(c => c + (255 - c) * k)).map(Math.round);
      moved[3] = 1;
      if (clears(moved)) return {steps: step, color: moved};
    }
    return null;
  };

  const options = [walk('black'), walk('white')].filter(Boolean);
  if (options.length === 0) return null;
  return options.sort((a, b) => a.steps - b.steps)[0].color;
}

/*
 * The pairs the stylesheets themselves declare: every rule that paints a
 * colour on a background of its own (a badge, a destructive button, a key
 * cap), read from the three shipped stylesheets, theme-scoped rules for their
 * theme only. A token is corrected against ALL of them at once, together with
 * its entry in CORRECT: correcting --color-on-error for the error toast alone
 * once turned the error badge of nineteen dark themes to 2.6:1.
 */
const {tokens} = loadTokens({withOverrides: false});
const resolveExpr = makeExpressionResolver(tokens);
const RULE_PAIRS = rulePairs();

const blocks = [];
const unfixable = [];
let fixed = 0;

/** A theme's descendant rule stops at a nested theme (see build-astryx-theme.mjs). */
const scoped = (theme, selector) => {
  const attr = `[data-astryx-theme="${theme}"]`;
  const boundary = `:where(:not(${attr} [data-astryx-theme]:not(${attr}) *))`;
  const pseudo = selector.search(/::[a-z-]+(\([^)]*\))?\s*$/i);
  return `${attr} ` + (pseudo === -1 ? selector + boundary : selector.slice(0, pseudo) + boundary + selector.slice(pseudo));
};

for (const theme of THEMES) {
  const declarations = [];
  const ruleOverrides = [];

  // Every background each foreground token is read on in this theme.
  const groups = new Map();
  const add = (token, entry) => {
    if (!groups.has(token)) groups.set(token, []);
    groups.get(token).push(entry);
  };
  for (const {token, as, on} of CORRECT) {
    if (as) continue;
    for (const b of on) add(token, {bg: `var(${b})`, min: TARGET, label: b});
  }
  const literalRules = [];
  for (const pair of pairsFor(theme, RULE_PAIRS)) {
    const token = leadingToken(tokens, theme, pair.fg);
    if (token) add(token, {...pair, label: pair.selector, rule: true});
    else literalRules.push(pair);
  }

  const measure = (fgExpr, entries, scheme) => {
    const canvas = resolveExpr(theme, 'var(--color-background-body)', scheme) ?? [255, 255, 255, 1];
    const rawFg = resolveExpr(theme, fgExpr, scheme);
    const surfaces = entries.map(e => resolveExpr(theme, e.bg, scheme));
    if (!rawFg || surfaces.some(b => !b)) return null;
    const composited = surfaces.map(b => composite(b, canvas));
    const fg = composite(rawFg, composited[0]);
    return {fg, surfaces: composited, ratios: composited.map(bg => contrast(fg, bg))};
  };

  // A colour that cannot be met by moving the shared token is corrected on the
  // rule that reads it, for this theme only.
  const overrideRule = (pair, fgExpr, schemes = ['light', 'dark'], kept = {}) => {
    const value = {};
    let needed = false;
    for (const scheme of ['light', 'dark']) {
      const m = measure(fgExpr, [pair], scheme);
      if (!m) return;
      // A scheme the token correction already serves keeps the token's value.
      if (!schemes.includes(scheme) && kept[scheme] && parseColor(kept[scheme])) { value[scheme] = kept[scheme]; continue; }
      if (m.ratios[0] >= pair.min) { value[scheme] = toHex(m.fg); continue; }
      const corrected = correct(m.fg, m.surfaces, [pair.min]);
      if (!corrected) { unfixable.push({theme, scheme, token: pair.selector, worst: m.ratios[0]}); return; }
      value[scheme] = toHex(corrected);
      needed = true;
      fixed++;
      console.log(`  ${theme.padEnd(10)} ${scheme.padEnd(5)} ${pair.selector} ${m.ratios[0].toFixed(2)}:1 -> ${contrast(corrected, m.surfaces[0]).toFixed(2)}:1  ${toHex(m.fg)} -> ${toHex(corrected)}`);
    }
    if (needed) ruleOverrides.push(`${scoped(theme, pair.selector)} {\n  color: light-dark(${value.light}, ${value.dark});\n}`);
  };

  for (const [token, all] of groups) {
    // A background this reader cannot resolve (none, color-mix()) is left to
    // the design review; it must not stop the token's other pairs.
    const entries = all.filter(e => ['light', 'dark'].every(scheme => resolveExpr(theme, e.bg, scheme)));
    if (entries.length === 0) continue;
    const value = {};
    let needed = false;
    let usable = true;
    const failingRules = [];

    for (const scheme of ['light', 'dark']) {
      const m = measure(`var(${token})`, entries, scheme);
      if (!m) { usable = false; break; }
      const failing = entries.filter((e, i) => m.ratios[i] < e.min);
      if (failing.length === 0) { value[scheme] = side(theme, token, scheme); continue; }

      const corrected = correct(m.fg, m.surfaces, entries.map(e => e.min));
      if (!corrected) {
        // No one value serves every background: correct the rules instead,
        // and report a hand-listed pair that is left failing.
        for (const e of failing) {
          if (e.rule) failingRules.push({...e, scheme});
          else unfixable.push({theme, scheme, token: `${token} on ${e.label}`, worst: Math.min(...m.ratios)});
        }
        value[scheme] = side(theme, token, scheme);
        continue;
      }
      value[scheme] = toHex(corrected);
      needed = true;
      fixed++;
      const worst = Math.min(...failing.map(e => m.ratios[entries.indexOf(e)]));
      console.log(
        `  ${theme.padEnd(10)} ${scheme.padEnd(5)} ${token.padEnd(24)} ` +
        `${worst.toFixed(2)}:1 -> ok on ${entries.length} background(s)  ${toHex(m.fg)} -> ${toHex(corrected)}` +
        `  (${failing.map(e => e.label).join('; ')})`
      );
    }

    if (needed && usable) {
      // A side kept as written may be a var(); a light-dark() pair needs colours.
      for (const scheme of ['light', 'dark']) {
        if (!parseColor(value[scheme])) {
          const c = resolveExpr(theme, `var(${token})`, scheme);
          value[scheme] = c ? toHex(c) : value[scheme];
        }
      }
      if (parseColor(value.light) && parseColor(value.dark)) {
        declarations.push(`  ${token}: light-dark(${value.light}, ${value.dark});`);
      }
    }
    const bySelector = new Map();
    for (const e of failingRules) {
      if (!bySelector.has(e.selector)) bySelector.set(e.selector, {pair: e, schemes: []});
      bySelector.get(e.selector).schemes.push(e.scheme);
    }
    for (const {pair, schemes} of bySelector.values()) {
      overrideRule(pair, `var(${token})`, schemes, value);
    }
  }
  for (const pair of literalRules) overrideRule(pair, pair.fg);

  // The status inks keep their own token (see CORRECT).
  for (const {token, as, on} of CORRECT) {
    if (!as) continue;
    const value = {};
    let needed = false;
    let usable = true;
    for (const scheme of ['light', 'dark']) {
      const canvas = resolve(theme, '--color-background-body', scheme) ?? [255, 255, 255, 1];
      const rawFg = resolve(theme, token, scheme);
      const backgrounds = on.map(b => resolve(theme, b, scheme));
      if (!rawFg || backgrounds.some(b => !b)) { usable = false; break; }
      const surfaces = backgrounds.map(b => composite(b, canvas));
      const fg = composite(rawFg, surfaces[0]);
      const worst = Math.min(...surfaces.map(bg => contrast(fg, bg)));
      if (worst >= TARGET) {
        const written = side(theme, token, scheme);
        value[scheme] = !parseColor(written) ? toHex(fg) : written;
        continue;
      }
      const corrected = correct(fg, surfaces);
      if (!corrected) { unfixable.push({theme, scheme, token, worst}); usable = false; break; }
      value[scheme] = toHex(corrected);
      needed = true;
      fixed++;
      console.log(`  ${theme.padEnd(10)} ${scheme.padEnd(5)} ${as.padEnd(24)} ${worst.toFixed(2)}:1 -> ok  ${toHex(fg)} -> ${toHex(corrected)}`);
    }
    if (needed && usable && parseColor(value.light) && parseColor(value.dark)) {
      declarations.push(`  ${as}: light-dark(${value.light}, ${value.dark});`);
    }
  }

  if (declarations.length > 0) {
    blocks.push(`[data-astryx-theme="${theme}"] {\n${declarations.join('\n')}\n}`);
  }
  blocks.push(...ruleOverrides);
}

const header = `/*
 * Contrast corrections — GENERATED by Build/Scripts/build-contrast-overrides.mjs.
 *
 * A handful of Astryx's own token values sit just below WCAG 2.2 AA. Each rule
 * below moves ONE foreground token by the smallest step that reaches 4.5:1
 * against every surface it is read on, so the theme keeps its hue and its
 * character; everything that already passed is untouched.
 *
 * This is a deliberate divergence from upstream, and the reason is that a theme
 * sold for public-sector and corporate TYPO3 has to meet AA.
 *
 * The --g-ink-* tokens are the one exception to "move the token itself": the
 * status colours double as pale fills, so their readable ink version goes to a
 * token of its own, which Icon and Text read with the status colour as the
 * fallback.
 *
 * The build puts this file in the astryx-theme layer (see build-astryx-css.mjs)
 * — in any earlier layer the theme block it corrects would simply win.
 *
 * Re-run the generator after updating the vendored tokens; verify with
 * Build/Scripts/audit-contrast.mjs.
 */`;

fs.writeFileSync(OVERRIDE_CSS, `${header}\n\n${blocks.join('\n\n')}\n`);

for (const u of unfixable) {
  console.warn(`  ! ${u.theme} ${u.scheme} ${u.token}: no value on the black–white axis reaches ${TARGET}:1 on every surface (worst ${u.worst.toFixed(2)}:1)`);
}
console.log(`\n${fixed} value(s) corrected in ${blocks.length} block(s).`);
