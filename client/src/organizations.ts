/**
 * `organizations` namespace.
 *  - `list` unwraps to `{ organizations: { data: [...] } }`.
 *  - `switch` is `raw` because callers read the whole `{ data: { organization,
 *    user } }` body.
 */
import type { Http } from './http.js'

export function organizationsNamespace(http: Http) {
  return {
    /** List organizations the user belongs to → unwraps `data`. */
    list<T = unknown>(opts?: { signal?: AbortSignal }): Promise<T> {
      return http.get<T>('/organizations', { signal: opts?.signal })
    },

    /** One organization, with its collection quota → unwraps `data`. */
    get<T = unknown>(organizationId: string | number, opts?: { signal?: AbortSignal }): Promise<T> {
      return http.get<T>(`/organizations/${organizationId}`, { signal: opts?.signal })
    },

    /** Switch the active organization (raw — caller wants the whole body). */
    switch<T = unknown>(organizationId: string | number): Promise<T> {
      return http.post<T>(`/organizations/${organizationId}/switch`, { raw: true })
    },

    /** Members of one organization → unwraps to `{ users }`. */
    members<T = unknown>(organizationId: string | number, opts?: { signal?: AbortSignal }): Promise<T> {
      return http.get<T>(`/organizations/${organizationId}/users`, { signal: opts?.signal })
    },
    // Adding, changing and removing members happen in TYDIR (its invitations
    // and roles); TYDAL follows its events.
  }
}

export type OrganizationsNamespace = ReturnType<typeof organizationsNamespace>
