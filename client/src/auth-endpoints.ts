/**
 * `auth` namespace — the authentication endpoints.
 *
 *  - `refresh` is `raw` (callers read the whole `{ data: { token,
 *    expires_in } }` body, which is NOT the standard `success`-wrapped shape).
 *  - No `login`: people sign in to TYDAL through TYDIR, the Eonity account
 *    directory (TYDAL's docs/architecture/TYDIR.md).
 *  - `me` uses the standard envelope → unwraps to `{ user }`.
 *  - `logout` is fire-and-forget.
 *
 * Note: distinct from `auth.ts`, which defines the `TokenProvider` *strategy*.
 */
import type { Http } from './http.js'

export function authNamespace(http: Http) {
  return {
    /** Invalidate the current token server-side. */
    logout(): Promise<unknown> {
      return http.post('/logout')
    },

    /** Current user → unwraps to `{ user }`. */
    me<T = unknown>(): Promise<T> {
      return http.get<T>('/me')
    },

    /** Refresh the token (raw body). */
    refresh<T = unknown>(): Promise<T> {
      return http.post<T>('/refresh', { raw: true })
    },
  }
}

export type AuthNamespace = ReturnType<typeof authNamespace>
