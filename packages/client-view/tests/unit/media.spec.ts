/**
 * PL-8 Session B — `setMediaSrc`: the browser must be able to CHOOSE the signed link before it leaves the markup. The attribute stays
 * until `loadstart` (or `error`), then goes; a link set later by someone else is never removed by an old listener. jsdom does not load
 * media, so the events a browser fires are fired here by hand; the real browser is proven by the portal's Playwright spec.
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { defineComponent, h, withDirectives } from 'vue'

import { setMediaSrc, vSignedSrc } from '../../src/player/media'

const LINK = 'https://store.example.test/ad.mp4?X-Amz-Signature=abc'

describe('setMediaSrc', () => {
  it('keeps the attribute until the browser has started loading (loadstart), then removes it', () => {
    const v = document.createElement('video')
    setMediaSrc(v, LINK)
    // Removed at once, the browser would find no source to choose (the bug the first build had).
    expect(v.getAttribute('src')).toBe(LINK)
    v.dispatchEvent(new Event('loadstart'))
    expect(v.getAttribute('src')).toBeNull()
    expect(v.outerHTML).not.toContain('Signature')
  })

  it('an error also removes it', () => {
    const v = document.createElement('video')
    setMediaSrc(v, LINK)
    v.dispatchEvent(new Event('error'))
    expect(v.getAttribute('src')).toBeNull()
  })

  it('an old listener never removes a newer link, and fires once', () => {
    const v = document.createElement('video')
    setMediaSrc(v, LINK)
    v.dispatchEvent(new Event('loadstart'))
    v.setAttribute('src', 'https://store.example.test/other.mp4')
    v.dispatchEvent(new Event('loadstart'))
    expect(v.getAttribute('src')).toBe('https://store.example.test/other.mp4')
  })
})

describe('v-signed-src (PL-8X, tech-debt 189)', () => {
  const Player = defineComponent({
    props: { url: { type: String, required: true }, label: { type: String, default: '' } },
    render() {
      return withDirectives(h('video', { title: this.label }), [[vSignedSrc, this.url]])
    },
  })

  it('gives the link when the player appears and when it changes, not when something else does', async () => {
    const w = mount(Player, { props: { url: LINK } })
    expect(w.element.getAttribute('src')).toBe(LINK)
    w.element.dispatchEvent(new Event('loadstart'))
    expect(w.html()).not.toContain('Signature')
    await w.setProps({ label: 'Ad 1' })
    expect(w.html()).toContain('Ad 1')
    expect(w.element.getAttribute('src')).toBeNull()
    await w.setProps({ url: `${LINK}2` })
    expect(w.element.getAttribute('src')).toBe(`${LINK}2`)
  })
})
