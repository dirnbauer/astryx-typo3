/**
 * Reading the Astryx theme tokens out of the generated stylesheet.
 *
 * Two scripts need this — the contrast audit and the contrast corrections
 * generator — and when they each had their own parser they disagreed: one
 * truncated the 8-digit hex `#0171E333` to a saturated `#0171E3` and reported
 * badge failures at 1.3:1 that no reader has ever seen, because those tints are
 * 20% alpha over the page. A correction computed from that would have turned
 * the pink badge label black to "fix" a problem that did not exist.
 *
 * So the parser lives here once, and both scripts import it.
 */

import * as fs from 'node:fs';
import * as path from 'node:path';
import {fileURLToPath} from 'node:url';

export const EXT_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
export const THEME_CSS = path.join(EXT_ROOT, 'Resources/Public/Css/astryx-theme.css');
export const OVERRIDE_CSS = path.join(EXT_ROOT, 'Resources/Private/Css/astryx/07-contrast-overrides.css');

/** Every theme, from the generated registry — never a second hardcoded list. */
export const THEMES = JSON.parse(
  fs.readFileSync(path.join(EXT_ROOT, 'Build/Data/theme-registry.json'), 'utf8')
).themes.map(theme => theme.id);
export const HUES = ['red', 'orange', 'yellow', 'green', 'teal', 'cyan', 'blue', 'purple', 'pink'];

// ------------------------------------------------------------------ colour

/** @returns {[number,number,number,number]|null} r,g,b in 0-255 plus alpha 0-1 */
export function parseColor(value) {
  const input = String(value ?? '').trim();

  const hex = input.match(/^#([0-9a-f]{3,8})$/i);
  if (hex) {
    let h = hex[1];
    if (h.length === 3 || h.length === 4) h = [...h].map(c => c + c).join('');
    const n = p => parseInt(h.slice(p, p + 2), 16);
    return [n(0), n(2), n(4), h.length === 8 ? n(6) / 255 : 1];
  }

  const rgb = input.match(/^rgba?\(([^)]+)\)$/i);
  if (rgb) {
    const parts = rgb[1].split(/[,/]/).map(p => p.trim());
    const channel = p => (p.endsWith('%') ? Math.round(parseFloat(p) * 2.55) : parseFloat(p));
    return [channel(parts[0]), channel(parts[1]), channel(parts[2]), parts[3] === undefined ? 1 : parseFloat(parts[3])];
  }

  return null;
}

export const toHex = rgb =>
  '#' + rgb.slice(0, 3).map(c => Math.max(0, Math.min(255, Math.round(c))).toString(16).padStart(2, '0')).join('');

/** Paint a possibly translucent colour onto an opaque one. */
export function composite(fg, bg) {
  if (fg[3] >= 1) return fg;
  return [0, 1, 2].map(i => Math.round(fg[i] * fg[3] + bg[i] * (1 - fg[3]))).concat(1);
}

export function luminance([r, g, b]) {
  const channel = v => {
    const s = v / 255;
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

export function contrast(fg, bg) {
  const a = luminance(fg);
  const b = luminance(bg);
  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

// --------------------------------------------------------------- the CSS

/**
 * Bodies of every rule whose selector is exactly `selector`.
 *
 * Brace-matched rather than regex-matched: a lazy `\{([\s\S]*?)\}` stops at the
 * first closing brace, which is wrong the moment a block contains a nested
 * rule, and the selector has to match exactly or `:root` would also collect
 * `:root.light` and `[data-astryx-theme="x"]` would collect its descendant
 * typography rules.
 */
function blockBodies(css, selector) {
  const bodies = [];
  let i = 0;

  while ((i = css.indexOf(selector, i)) !== -1) {
    const before = css[i - 1];
    // Not a selector start if something selector-ish runs into it.
    if (before !== undefined && /[\w.#\-\[\]"=:]/.test(before)) {
      i += selector.length;
      continue;
    }

    let j = i + selector.length;
    while (j < css.length && /\s/.test(css[j])) j++;
    if (css[j] !== '{') {
      i += selector.length;
      continue;
    }

    let depth = 0;
    let k = j;
    for (; k < css.length; k++) {
      if (css[k] === '{') depth++;
      else if (css[k] === '}' && --depth === 0) break;
    }

    bodies.push(css.slice(j + 1, k));
    i = k;
  }

  return bodies;
}

function declarationsOf(bodies) {
  const out = {};
  for (const body of bodies) {
    for (const [, name, value] of body.matchAll(/(--[a-z0-9-]+)\s*:\s*([^;]+);/g)) {
      out[name] = value.trim();
    }
  }
  return out;
}

/**
 * @param {{withOverrides?: boolean}} options
 *   withOverrides — include the generated corrections. The audit wants them
 *   (it measures what ships); the corrections generator must not have them
 *   (it measures the upstream palette, so re-running it is idempotent).
 */
export function loadTokens({withOverrides = true} = {}) {
  let css = fs.readFileSync(THEME_CSS, 'utf8');
  if (withOverrides && fs.existsSync(OVERRIDE_CSS)) {
    css += '\n' + fs.readFileSync(OVERRIDE_CSS, 'utf8');
  }

  const base = declarationsOf(blockBodies(css, ':root'));
  const tokens = {};
  for (const theme of THEMES) {
    tokens[theme] = {...base, ...declarationsOf(blockBodies(css, `[data-astryx-theme="${theme}"]`))};
  }

  /** The declared value, before light-dark() is split or var() is followed. */
  const raw = (theme, name) => tokens[theme][name];

  /** One side of a light-dark() pair, as written. */
  const side = (theme, name, scheme) => {
    const value = tokens[theme][name];
    const pair = String(value ?? '').match(/^light-dark\(\s*([^,]+),\s*(.+)\s*\)$/);
    return (pair ? (scheme === 'dark' ? pair[2] : pair[1]) : value ?? '').trim();
  };

  /** Follow var() and light-dark() down to an actual colour. */
  const resolve = (theme, name, scheme, seen = new Set()) => {
    if (seen.has(name)) return null;
    seen.add(name);

    let value = tokens[theme][name];
    if (!value) return null;

    const ref = value.match(/^var\(\s*(--[a-z0-9-]+)\s*(?:,\s*([^)]+))?\)$/);
    if (ref) return resolve(theme, ref[1], scheme, seen) ?? (ref[2] ? parseColor(ref[2]) : null);

    const pair = value.match(/^light-dark\(\s*([^,]+),\s*(.+)\s*\)$/);
    if (pair) value = (scheme === 'dark' ? pair[2] : pair[1]).trim();

    return parseColor(value);
  };

  return {tokens, raw, side, resolve};
}

// ------------------------------------------------------- the rules, read

export const COMPONENT_CSS = path.join(EXT_ROOT, 'Resources/Public/Css/astryx-components.css');
export const CHROME_CSS = path.join(EXT_ROOT, 'Resources/Public/Css/astryx.css');

/**
 * Every style rule of a stylesheet, flattened out of @layer/@media/@supports.
 *
 * @returns {Array<{selectors: string[], decls: Record<string,string>, at: string[], order: number}>}
 */
export function cssRules(css) {
  const rules = [];
  const text = css.replace(/\/\*[\s\S]*?\*\//g, '');
  let order = 0;

  const walk = (src, at) => {
    let i = 0;
    while (i < src.length) {
      const open = src.indexOf('{', i);
      if (open === -1) break;
      const prelude = src.slice(i, open).trim().replace(/^[;}\s]+/, '');
      let depth = 0;
      let k = open;
      for (; k < src.length; k++) {
        if (src[k] === '{') depth++;
        else if (src[k] === '}' && --depth === 0) break;
      }
      const body = src.slice(open + 1, k);
      if (prelude.startsWith('@')) {
        if (/^@(layer|media|supports|container|scope)\b/.test(prelude)) walk(body, [...at, prelude]);
      } else if (body.includes('{')) {
        // CSS nesting is not used by these stylesheets; a nested body is skipped
        // rather than misread.
      } else {
        const decls = {};
        for (const d of body.split(';')) {
          const c = d.indexOf(':');
          if (c > 0) decls[d.slice(0, c).trim().toLowerCase()] = d.slice(c + 1).trim().replace(/\s*!important$/, '');
        }
        rules.push({selectors: splitTopLevel(prelude, ','), decls, at, order: order++});
      }
      i = k + 1;
    }
  };
  walk(text, []);
  return rules;
}

/** Split on a separator outside parentheses and brackets. */
export function splitTopLevel(input, separator) {
  const parts = [];
  let depth = 0;
  let start = 0;
  for (let i = 0; i < input.length; i++) {
    const ch = input[i];
    if (ch === '(' || ch === '[') depth++;
    else if (ch === ')' || ch === ']') depth--;
    else if (ch === separator && depth === 0) {
      parts.push(input.slice(start, i).trim());
      start = i + 1;
    }
  }
  parts.push(input.slice(start).trim());
  return parts.filter(Boolean);
}

/**
 * A colour expression as a theme renders it: var() with fallbacks (nested),
 * light-dark(), hex, rgb(), transparent. Anything else (currentColor, inherit,
 * color-mix(), gradients) is null: not measurable here.
 */
export function makeExpressionResolver(tokens) {
  const resolveExpr = (theme, expr, scheme, seen = new Set()) => {
    const value = String(expr ?? '').trim();
    if (value === '') return null;
    if (value === 'transparent') return [0, 0, 0, 0];
    const fn = value.match(/^([a-z-]+)\(([\s\S]*)\)$/i);
    if (fn && fn[1] === 'var') {
      const [name, ...rest] = splitTopLevel(fn[2], ',');
      const fallback = rest.join(',');
      if (!seen.has(name) && tokens[theme][name] !== undefined) {
        const next = new Set(seen).add(name);
        const hit = resolveExpr(theme, tokens[theme][name], scheme, next);
        if (hit) return hit;
      }
      return fallback ? resolveExpr(theme, fallback, scheme, seen) : null;
    }
    if (fn && fn[1] === 'light-dark') {
      const [light, dark] = splitTopLevel(fn[2], ',');
      return resolveExpr(theme, scheme === 'dark' ? dark : light, scheme, seen);
    }
    return parseColor(value);
  };
  return resolveExpr;
}

// ------------------------------------------------- pairs the rules declare

/** The boundary build-astryx-theme.mjs appends to a theme's descendant rule. */
export const NESTED_THEME_BOUNDARY = /:where\(:not\(\[data-astryx-theme="[a-z0-9-]+"\] \[data-astryx-theme\]:not\(\[data-astryx-theme="[a-z0-9-]+"\]\) \*\)\)/;

/**
 * Why a rule that sets both a text colour and a background is not a pair to
 * measure. Each reason was checked against the stylesheet it names.
 */
const NOT_A_PAIR = [
  // WCAG 2.2 exempts inactive controls from 1.4.3 and 1.4.11.
  [/disabled/, 'disabled state'],
  // Inside an accent band the text and wash tokens are redefined to
  // --color-on-accent and a mix of it (00-primitives.css); the audit's
  // "text on an accent band" pair measures that.
  [/\[data-surface="accent"\]/, 'accent band, tokens redefined'],
  // The checkbox paints its tick in `color` only when checked, on the accent
  // fill the :checked rule sets; unchecked there is no glyph.
  [/^\.astryx-checkbox$/, 'unchecked box draws no glyph'],
  // The avatar's status dot uses `color` for the ring that separates it from
  // the photo, not for text.
  [/avatar-status-dot/, 'ring colour, not text'],
];

/** Glyphs and marks rather than words: 1.4.11 asks 3:1 of them. */
const GRAPHIC = [/(^|\s|>)svg$/, /-icon$/, /\.astryx-icon$/];

/**
 * Every rule of the shipped stylesheets that paints a colour on a background
 * of its own: a badge, a button, a key cap, a toast. Theme-scoped rules apply
 * to their theme only (the nested-theme boundary keeps them there), plain
 * rules to every theme.
 *
 * @returns {Array<{theme: string, selector: string, fg: string, bg: string, min: number, file: string}>}
 */
export function rulePairs() {
  const pairs = [];
  for (const file of [COMPONENT_CSS, CHROME_CSS, THEME_CSS]) {
    for (const rule of cssRules(fs.readFileSync(file, 'utf8'))) {
      if (rule.at.some(a => /forced-colors/.test(a))) continue;
      const fg = rule.decls.color;
      const bg = rule.decls['background-color'] ?? rule.decls.background;
      if (!fg || !bg) continue;
      // A rule that redefines colour tokens for its own subtree measures
      // against values this reader does not apply.
      if (Object.keys(rule.decls).some(name => name.startsWith('--color-'))) continue;
      for (const raw of rule.selectors) {
        const scoped = raw.match(/^\[data-astryx-theme="([a-z0-9-]+)"\]\s+([\s\S]+)$/);
        if (!scoped && raw.includes('data-astryx-theme')) continue;
        const theme = scoped ? scoped[1] : '*';
        const selector = (scoped ? scoped[2] : raw).replace(NESTED_THEME_BOUNDARY, '').trim();
        if (NOT_A_PAIR.some(([pattern]) => pattern.test(selector))) continue;
        const min = GRAPHIC.some(pattern => pattern.test(selector)) ? 3 : 4.5;
        pairs.push({theme, selector, fg, bg, min, file: path.basename(file)});
      }
    }
  }
  return pairs;
}

/** The first token in a var() chain that the theme declares, if any. */
export function leadingToken(tokens, theme, expr) {
  let value = String(expr ?? '').trim();
  for (let guard = 0; guard < 8; guard++) {
    const m = value.match(/^var\(\s*(--[a-z0-9-]+)\s*(?:,([\s\S]*))?\)$/i);
    if (!m) return null;
    if (tokens[theme][m[1]] !== undefined) return m[1];
    if (!m[2]) return null;
    value = m[2].trim();
  }
  return null;
}

/**
 * The pairs in effect for one theme: its own rules, and the shared rules it
 * does not replace. A theme rule sits in the astryx-theme layer, which beats
 * the component layer outright, so a shared rule with the same selector is
 * never on screen in that theme (stone's destructive button is text-red on
 * background-red, not the component default).
 */
export function pairsFor(theme, pairs) {
  const own = new Set(pairs.filter(p => p.theme === theme).map(p => p.selector));
  return pairs.filter(p => p.theme === theme || (p.theme === '*' && !own.has(p.selector)));
}
