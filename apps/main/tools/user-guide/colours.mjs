// The guide's marker colour (ruling 1 of 2026-12-15): ONE colour the product never draws with, so a number or a frame of the guide is
// never taken for a mark of the product (a client's drawing, a step circle, a counter).
//
// `productColours()` reads every colour the product can draw: the design tokens (packages/design-tokens), the review player's drawing
// colours, and every colour written in the source of the apps and shared packages (#hex, rgb(), rgba(), hsl()). `markProblems()` is the
// check: red when one of them is the marker colour, or so near it that the eye would not tell them apart (CIEDE2000 below NEAR).
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'

/** The marker: a badge and a frame in MARK, the number in INK, each with a thin EDGE so it reads on light and on dark parts. */
export const MARK = '#a1ff00'
export const INK = '#111111'
export const EDGE = '#111111'
/**
 * Two colours nearer than this (CIEDE2000) are counted as the same colour to the eye. Chosen 2026-12-15: MARK is the colour farthest from
 * every colour the product draws (nearest: the product's green #34c77b at 22.5); white, first proposed, is drawn by the product itself
 * (the drawing tools' white and the tokens' #ffffff), and the pilot's pink #ff2e93 was 7.0 from the product's #d6428f.
 */
export const NEAR = 15

const ROOTS = [
  'packages/design-tokens/src',
  'packages/design-tokens/tokens.css',
  'packages/design-tokens/native.css',
  'packages/client-view/src',
  'packages/ui/src',
  'apps/main/src',
  'apps/portal/src',
  'apps/admin/src',
]
const SKIP = /(\.spec\.|\/tests?\/|\/__tests__\/|\/locales\/|node_modules)/

function files(path) {
  const st = statSync(path, { throwIfNoEntry: false })
  if (!st) return []
  if (st.isFile()) return [path]
  return readdirSync(path).flatMap((n) => files(join(path, n)))
}

function toRgb(text) {
  const t = text.toLowerCase()
  let m = /^#([0-9a-f]{3})$/.exec(t)
  if (m) return [...m[1]].map((c) => parseInt(c + c, 16))
  m = /^#([0-9a-f]{6})([0-9a-f]{2})?$/.exec(t)
  if (m) return [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16))
  m = /^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/.exec(t)
  if (m) return [m[1], m[2], m[3]].map(Number)
  m = /^hsla?\(\s*([\d.]+)(?:deg)?[\s,]+([\d.]+)%[\s,]+([\d.]+)%/.exec(t)
  if (m) {
    const [h, s, l] = [Number(m[1]), Number(m[2]) / 100, Number(m[3]) / 100]
    const a = s * Math.min(l, 1 - l)
    const f = (n) => {
      const k = (n + h / 30) % 12
      return Math.round(255 * (l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1))))
    }
    return [f(0), f(8), f(4)]
  }
  return null
}
const hex = (rgb) => '#' + rgb.map((x) => Math.round(x).toString(16).padStart(2, '0')).join('')

/** Every colour the product can draw, once each, with the files it is written in. */
export function productColours(repo) {
  const found = new Map()
  const pattern =
    /#[0-9a-fA-F]{8}\b|#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b|rgba?\([^)]*\)|hsla?\([^)]*\)/g
  for (const root of ROOTS)
    for (const f of files(join(repo, root))) {
      if (SKIP.test(f) || !/\.(vue|ts|css|scss)$/.test(f)) continue
      for (const m of readFileSync(f, 'utf8').matchAll(pattern)) {
        const rgb = toRgb(m[0])
        if (!rgb || rgb.some((x) => Number.isNaN(x))) continue
        const key = hex(rgb)
        const entry = found.get(key) ?? { hex: key, where: [] }
        const at = relative(repo, f)
        if (!entry.where.includes(at)) entry.where.push(at)
        found.set(key, entry)
      }
    }
  return [...found.values()]
}

function lab(c) {
  const lin = toRgb(c).map((v) => {
    const x = v / 255
    return x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4
  })
  const [r, g, b] = lin
  const xyz = [
    (r * 0.4124 + g * 0.3576 + b * 0.1805) / 0.95047,
    r * 0.2126 + g * 0.7152 + b * 0.0722,
    (r * 0.0193 + g * 0.1192 + b * 0.9505) / 1.08883,
  ].map((t) => (t > 0.008856 ? Math.cbrt(t) : 7.787 * t + 16 / 116))
  return [116 * xyz[1] - 16, 500 * (xyz[0] - xyz[1]), 200 * (xyz[1] - xyz[2])]
}

/** CIEDE2000: how far apart two colours look. Below about 2 most people see no difference; 10 is clearly another shade. */
export function deltaE(c1, c2) {
  const [L1, a1, b1] = lab(c1)
  const [L2, a2, b2] = lab(c2)
  const rad = Math.PI / 180
  const C1 = Math.hypot(a1, b1)
  const C2 = Math.hypot(a2, b2)
  const Cm = (C1 + C2) / 2
  const G = 0.5 * (1 - Math.sqrt(Cm ** 7 / (Cm ** 7 + 25 ** 7)))
  const a1p = (1 + G) * a1
  const a2p = (1 + G) * a2
  const C1p = Math.hypot(a1p, b1)
  const C2p = Math.hypot(a2p, b2)
  const h = (b, a) => (b === 0 && a === 0 ? 0 : (Math.atan2(b, a) / rad + 360) % 360)
  const h1p = h(b1, a1p)
  const h2p = h(b2, a2p)
  const dLp = L2 - L1
  const dCp = C2p - C1p
  let dhp = 0
  if (C1p * C2p !== 0)
    dhp =
      Math.abs(h2p - h1p) <= 180 ? h2p - h1p : h2p - h1p > 180 ? h2p - h1p - 360 : h2p - h1p + 360
  const dHp = 2 * Math.sqrt(C1p * C2p) * Math.sin((dhp * rad) / 2)
  const Lmp = (L1 + L2) / 2
  const Cmp = (C1p + C2p) / 2
  let hmp = h1p + h2p
  if (C1p * C2p !== 0)
    hmp =
      Math.abs(h1p - h2p) <= 180
        ? (h1p + h2p) / 2
        : h1p + h2p < 360
          ? (h1p + h2p + 360) / 2
          : (h1p + h2p - 360) / 2
  const T =
    1 -
    0.17 * Math.cos((hmp - 30) * rad) +
    0.24 * Math.cos(2 * hmp * rad) +
    0.32 * Math.cos((3 * hmp + 6) * rad) -
    0.2 * Math.cos((4 * hmp - 63) * rad)
  const dTh = 30 * Math.exp(-(((hmp - 275) / 25) ** 2))
  const RC = 2 * Math.sqrt(Cmp ** 7 / (Cmp ** 7 + 25 ** 7))
  const SL = 1 + (0.015 * (Lmp - 50) ** 2) / Math.sqrt(20 + (Lmp - 50) ** 2)
  const SC = 1 + 0.045 * Cmp
  const SH = 1 + 0.015 * Cmp * T
  const RT = -Math.sin(2 * dTh * rad) * RC
  return Math.sqrt(
    (dLp / SL) ** 2 + (dCp / SC) ** 2 + (dHp / SH) ** 2 + RT * (dCp / SC) * (dHp / SH),
  )
}

/** The check of ruling 1: no colour of the product is the marker colour, or near it. */
export function markProblems(repo, mark = MARK) {
  const all = productColours(repo)
  const out = []
  if (all.length < 50)
    out.push(`only ${all.length} colours of the product were found: the colour search is broken`)
  for (const p of all) {
    const d = deltaE(mark, p.hex)
    if (d < NEAR)
      out.push(
        `the product draws ${p.hex} (in ${p.where[0]}), ${d.toFixed(1)} from the marker colour ${mark}`,
      )
  }
  const nearest = all.reduce((best, p) => {
    const d = deltaE(mark, p.hex)
    return best === null || d < best.d ? { d, p } : best
  }, null)
  return { problems: out, count: all.length, nearest }
}
