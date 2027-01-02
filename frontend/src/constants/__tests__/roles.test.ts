import { describe, expect, it } from 'vitest'
import type { User } from '../../api/authService'
import { canChangeResource } from '../roles'

const user = (role: string, permissions: string[], extra = {}) =>
  ({ id: 'me', current_organization_role: role, permissions, ...extra }) as unknown as User
const mine = { user_owner_id: 'me' }
const theirs = { user_owner_id: 'someone' }

// The same answers as the server's ResourcePolicy.
describe('canChangeResource', () => {
  it('never lets a viewer change anything, not even their own', () => {
    const viewer = user('viewer', ['resources.view', 'resources.download'])
    expect(canChangeResource(viewer, 'resources.update', theirs)).toBe(false)
    expect(canChangeResource(viewer, 'resources.update', mine)).toBe(false)
  })
  it('lets an editor change everything, and delete only their own', () => {
    const editor = user('editor', ['resources.update', 'resources.delete'])
    expect(canChangeResource(editor, 'resources.update', mine)).toBe(true)
    expect(canChangeResource(editor, 'resources.update', theirs)).toBe(true)
    expect(canChangeResource(editor, 'resources.delete', mine)).toBe(true)
    expect(canChangeResource(editor, 'resources.delete', theirs)).toBe(false)
  })
  it('lets admins, owners and platform administrators change everyone\'s', () => {
    expect(canChangeResource(user('admin', ['resources.*']), 'resources.update', theirs)).toBe(true)
    expect(canChangeResource(user('owner', ['resources.*']), 'resources.delete', theirs)).toBe(true)
    expect(canChangeResource(user('viewer', [], { is_superadmin: true }), 'resources.update', theirs)).toBe(true)
  })
  it('offers nothing before the person or the resource is known', () => {
    expect(canChangeResource(null, 'resources.update', mine)).toBe(false)
    expect(canChangeResource(user('owner', ['resources.*']), 'resources.update', null)).toBe(false)
  })
})
