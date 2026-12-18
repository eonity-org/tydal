/**
 * TYDIR, the Eonity account directory (docs/architecture/TYDIR.md): people,
 * organizations and roles live there; TYDAL signs people in only through it.
 */
export const TYDIR_URL = (import.meta.env.VITE_TYDIR_URL || '').replace(/\/$/, '')

/** A TYDIR page, with "Back to TYDAL" in its header. */
export function tydirHref(path: string): string {
  const back = typeof window !== 'undefined' ? window.location.origin : ''
  return `${TYDIR_URL}${path}?from=tydal&back=${encodeURIComponent(back)}`
}
