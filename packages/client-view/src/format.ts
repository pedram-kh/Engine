/** Only `http` and `https` addresses become links; anything else is shown as plain text and never as an `href`. */
export function safeHref(url: string): string | null {
  try {
    const u = new URL(url)
    return u.protocol === 'http:' || u.protocol === 'https:' ? u.href : null
  } catch {
    return null
  }
}

export function formatDate(iso: string, locale: string): string {
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return ''
  try {
    return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short' }).format(d)
  } catch {
    return d.toISOString().slice(0, 10)
  }
}

/** A language written in itself ("Slovenčina"); the code itself when the browser does not know it. */
export function languageName(code: string, inLocale: string): string {
  try {
    const name = new Intl.DisplayNames([inLocale], { type: 'language' }).of(code)
    return name === undefined || name === code ? code.toUpperCase() : name
  } catch {
    return code.toUpperCase()
  }
}

export function countryName(code: string, inLocale: string): string {
  try {
    return new Intl.DisplayNames([inLocale], { type: 'region' }).of(code.toUpperCase()) ?? code
  } catch {
    return code
  }
}

const KNOWN = ['violet', 'green', 'blue', 'amber', 'teal', 'pink']
/** The colour key of a USP or persona as a CSS variable the views define (an unknown key is the neutral one). */
export function colorVar(key: string | null | undefined): string {
  return `var(--cv-c-${KNOWN.includes(key ?? '') ? key : 'neutral'})`
}

export function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w.charAt(0).toUpperCase())
    .join('')
}
