import type { ResourceData } from '../api/resourceService'
import { resolveStorageUrl } from './storageUrl'

/**
 * The picture that stands for a resource in cards and lists, or '' when it has
 * none. The one rule for every screen: a document's own file is never returned,
 * because an <img> can't show it.
 */
export function resourcePreviewUrl(
  resource: Pick<ResourceData, 'snapshot_file' | 'preview_snapshot_url'>,
  size: 'thumbnail' | 'small' = 'thumbnail',
): string {
  // The rendered first page of a PDF, or the cover of an audio file.
  if (resource.preview_snapshot_url) return resolveStorageUrl(resource.preview_snapshot_url)

  const file = resource.snapshot_file
  if (!file) return ''
  const urls = file.conversion_urls
  const sized = urls?.[size] || urls?.thumbnail || urls?.small
  if (sized) return resolveStorageUrl(sized)

  if (file.mime_type && !file.mime_type.startsWith('image/')) return ''
  return resolveStorageUrl(urls?.original || file.url)
}
