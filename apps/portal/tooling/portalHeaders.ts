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

export function portalHeaders(rawOrigin: string | undefined): string {
  const origin = storageOrigin(rawOrigin)
  const connect = origin === '' ? "'self'" : `'self' ${origin}`
  return `# PL-4.1 / PL-6X.1: GENERATED at build time by tooling/portalHeaders.ts (do not edit, not committed). Security headers for the portal host (Netlify format).
# The app loads only its own files and calls only its own origin (\`/api/v1/portal/...\`)${origin === '' ? '' : ', plus the one object-store origin that takes the upload parts'}.
/*
  Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src ${connect}; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'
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
      writeFileSync(path.join(dir, '_headers'), portalHeaders(process.env[STORAGE_ORIGIN_VARIABLE]))
    },
  }
}
