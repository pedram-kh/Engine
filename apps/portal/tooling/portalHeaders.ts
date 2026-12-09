import { mkdirSync, writeFileSync } from 'node:fs'
import path from 'node:path'

import type { Plugin } from 'vite'

/**
 * PL-6X.1 Part 0.5 — the portal host's security headers (Netlify format), written to `public/_headers` at build time.
 *
 * The only thing that differs per environment is where the portal may send an upload: the object-store origin the browser PUTs the file
 * parts to (PL-6X.1 uploads go straight to the bucket). The build variable is `CATALYST_PORTAL_STORAGE_ORIGIN`:
 *   - empty or unset  → `connect-src 'self'`, exactly as before PL-6X.1 (a portal without uploads reaches only its own origin);
 *   - an origin       → `connect-src 'self' <origin>`; one origin, https (plain http only for localhost / 127.0.0.1 in a local walk),
 *                       no path, no wildcard, no credentials. Anything else fails the build rather than loosening the policy.
 * Everything else in the policy is fixed: no third-party script, style or frame source.
 */
export const STORAGE_ORIGIN_VARIABLE = 'CATALYST_PORTAL_STORAGE_ORIGIN'

/** The origin to allow, or '' for none. Throws on anything that is not a plain origin. */
export function storageOrigin(raw: string | undefined): string {
  const value = (raw ?? '').trim()
  if (value === '') return ''
  let url: URL
  try {
    url = new URL(value)
  } catch {
    throw new Error(`${STORAGE_ORIGIN_VARIABLE} is not a URL.`)
  }
  const local = url.hostname === 'localhost' || url.hostname === '127.0.0.1'
  const protocolOk = url.protocol === 'https:' || (url.protocol === 'http:' && local)
  const plain =
    value.replace(/\/+$/, '') === url.origin && url.username === '' && url.password === ''
  if (!protocolOk || !plain || value.includes('*')) {
    throw new Error(
      `${STORAGE_ORIGIN_VARIABLE} must be one origin such as https://bucket.example (https; http only for localhost), with no path or wildcard.`,
    )
  }
  return url.origin
}

/**
 * PL-8 Part P (plan §2.4): where the portal calls the API. The build variable is the one the app itself reads, `VITE_API_BASE_URL`:
 *   - unset, empty, or a path starting with `/` (e.g. `/api/v1`) → '' (same origin, as before PL-8);
 *   - a full address such as https://api.example/api/v1 → exactly its origin (https; plain http only for localhost / 127.0.0.1);
 *   - anything else (no scheme, a wildcard, a user or password, a relative path without `/`, not a URL) fails the build.
 */
export const API_BASE_VARIABLE = 'VITE_API_BASE_URL'

export function apiOrigin(raw: string | undefined): string {
  const value = (raw ?? '').trim()
  if (value === '') return ''
  if (value.startsWith('/') && !value.startsWith('//') && !value.includes('*')) return ''
  let url: URL
  try {
    url = new URL(value)
  } catch {
    throw new Error(`${API_BASE_VARIABLE} is neither a path starting with / nor a full address.`)
  }
  const local = url.hostname === 'localhost' || url.hostname === '127.0.0.1'
  const protocolOk = url.protocol === 'https:' || (url.protocol === 'http:' && local)
  if (!protocolOk || url.username !== '' || url.password !== '' || value.includes('*')) {
    throw new Error(
      `${API_BASE_VARIABLE} must be a path starting with / or a full https address such as https://api.example/api/v1 (http only for localhost), with no wildcard or credentials.`,
    )
  }
  return url.origin
}

/** The two variables, as the build reads them. Exported so a test config can serve exactly the policy a build would write. */
export function portalHeaders(rawOrigin: string | undefined, rawApiBase?: string): string {
  const origin = storageOrigin(rawOrigin)
  const api = apiOrigin(rawApiBase)
  const extra = (...values: string[]): string =>
    values
      .filter((v) => v !== '')
      .map((v) => ` ${v}`)
      .join('')
  const connect = `'self'${extra(api, origin)}`
  // PL-8 (RQ12): ad thumbnails come from the bucket by short signed links; concept, script and creator pictures are read through the
  // API (PL-4.2 ruling 13). Ad videos come from the bucket too.
  const img = `'self' data: blob:${extra(api, origin)}`
  const media = `'self' blob:${extra(origin)}`
  return `# PL-4.1 / PL-6X.1 / PL-8: GENERATED at build time by tooling/portalHeaders.ts (do not edit, not committed). Security headers for the portal host (Netlify format).
# The app loads only its own files; it calls ${api === '' ? 'its own origin (`/api/v1/portal/...`)' : 'the API at its own address'}${origin === '' ? '' : ', plus the one object-store origin (upload parts, ad videos and thumbnails)'}.
/*
  Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src ${img}; media-src ${media}; font-src 'self' data:; connect-src ${connect}; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'
  X-Content-Type-Options: nosniff
  Referrer-Policy: same-origin
  X-Frame-Options: DENY
  Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()
  Strict-Transport-Security: max-age=31536000; includeSubDomains
  Cache-Control: no-store
/assets/*
  Cache-Control: public, max-age=31536000, immutable
`
}

/** Vite plugin: writes `public/_headers` before the build copies `public/` into `dist/`. */
export function portalHeadersPlugin(root: string): Plugin {
  return {
    name: 'catalyst-portal-headers',
    apply: 'build',
    buildStart() {
      const dir = path.join(root, 'public')
      mkdirSync(dir, { recursive: true })
      writeFileSync(
        path.join(dir, '_headers'),
        portalHeaders(process.env[STORAGE_ORIGIN_VARIABLE], process.env[API_BASE_VARIABLE]),
      )
    },
  }
}
