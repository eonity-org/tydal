import { describe, expect, it } from 'vitest'
import type { ResourceData } from '../../api/resourceService'
import { resourcePreviewUrl } from '../resourcePreview'

const file = (mime_type: string, extra = {}) =>
  ({ mime_type, url: 'https://x/file', conversion_urls: { original: 'https://x/file' }, ...extra }) as unknown as ResourceData['snapshot_file']

describe('resourcePreviewUrl', () => {
  it("shows a PDF's rendered first page, not the PDF", () => {
    expect(resourcePreviewUrl({ snapshot_file: file('application/pdf'), preview_snapshot_url: 'https://x/preview.jpg' })).toBe('https://x/preview.jpg')
  })
  it('has nothing to show for a document without a preview', () => {
    expect(resourcePreviewUrl({ snapshot_file: file('application/pdf'), preview_snapshot_url: null })).toBe('')
    expect(resourcePreviewUrl({})).toBe('')
  })
  it('uses the size asked for, then the other one, then the picture itself', () => {
    const both = file('image/png', { conversion_urls: { thumbnail: 'https://x/t', small: 'https://x/s' } })
    expect(resourcePreviewUrl({ snapshot_file: both })).toBe('https://x/t')
    expect(resourcePreviewUrl({ snapshot_file: both }, 'small')).toBe('https://x/s')
    expect(resourcePreviewUrl({ snapshot_file: file('image/png', { conversion_urls: { thumbnail: 'https://x/t' } }) }, 'small')).toBe('https://x/t')
    expect(resourcePreviewUrl({ snapshot_file: file('image/svg+xml') })).toBe('https://x/file')
  })
})
