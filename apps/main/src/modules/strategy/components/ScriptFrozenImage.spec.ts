import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'

const seen: Array<string | null | undefined> = []
vi.mock('../composables/useAuthenticatedImage', () => ({
  useAuthenticatedImage: (source: () => string | null | undefined) => {
    seen.push(source())
    return { url: ref('blob:x'), failed: ref(false) }
  },
}))

import ScriptFrozenImage from './ScriptFrozenImage.vue'

const image = (hasThumbnail: boolean) =>
  ({
    id: 'i1',
    original_filename: 'storyboard.png',
    has_thumbnail: hasThumbnail,
    thumbnail_url: '/thumb',
    file_url: '/file',
  }) as never

describe('ScriptFrozenImage', () => {
  it('reads the thumbnail when there is one', () => {
    seen.length = 0
    mount(ScriptFrozenImage, { props: { image: image(true) } })
    expect(seen[0]).toBe('/thumb')
  })

  it('reads the file itself when the version has no thumbnail', () => {
    seen.length = 0
    const w = mount(ScriptFrozenImage, { props: { image: image(false) } })
    expect(seen[0]).toBe('/file')
    expect(w.find('img').exists()).toBe(true)
  })
})
