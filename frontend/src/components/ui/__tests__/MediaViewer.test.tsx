/**
 * What a browser can't show (Word, Excel, PowerPoint) used to open as an empty
 * dark panel: the viewer shows the file's picture, and always the way to it.
 */

import { describe, it, expect } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import MediaViewer, { type MediaFile } from '../MediaViewer'

const word: MediaFile = {
  id: 'f1',
  filename: 'order.docx',
  mime_type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  url: 'https://tydal.test/storage/r1/order.docx',
  picture_url: 'https://tydal.test/storage/r1/order.png',
}

describe('MediaViewer', () => {
  it('shows the picture of a Word file and how to download it', () => {
    render(<MediaViewer files={[word]} />)
    expect(screen.getByAltText('Preview of order.docx').getAttribute('src')).toBe(word.picture_url)
    const link = screen.getByRole('link', { name: 'Download' })
    expect(link.getAttribute('href')).toBe(word.url)
    expect(link.getAttribute('download')).toBe('order.docx')
  })

  it('still offers the download when there is no picture, or it does not load', () => {
    render(<MediaViewer files={[word]} />)
    fireEvent.error(screen.getByAltText('Preview of order.docx'))
    expect(screen.queryByAltText('Preview of order.docx')).toBeNull()
    expect(screen.getByText('This file can’t be shown here.')).not.toBeNull()
    expect(screen.getByRole('link', { name: 'Download' })).not.toBeNull()
  })

  it('offers the download of a picture too, but not of a file still being uploaded', () => {
    const photo = { id: 'f2', filename: 'sea.jpg', mime_type: 'image/jpeg', url: 'https://tydal.test/storage/r1/sea.jpg' }
    const { unmount } = render(<MediaViewer files={[photo]} />)
    expect(screen.getByRole('link', { name: 'Download sea.jpg' }).getAttribute('href')).toBe(photo.url)
    expect(screen.queryByText(/can’t be shown/)).toBeNull()
    unmount()
    render(<MediaViewer files={[{ ...photo, url: 'blob:x', isTemporary: true }]} />)
    expect(screen.queryByRole('link')).toBeNull()
  })
})
