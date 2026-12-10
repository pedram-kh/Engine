/**
 * PL-8 Session B — a signed link never stays in the page's markup (brief §3: "The link is set on the video element by script").
 *
 * `setMediaSrc` gives a video its link through the `src` property, then removes the `src` attribute. The HTML standard runs a media
 * element's load algorithm when `src` is set or changed, and says removing the attribute does not run it: the media that was chosen
 * keeps playing, while the serialised page no longer holds the link. Proven in a real browser by the Playwright specs, not here.
 *
 * `drawSignedImage` is the same rule for a thumbnail: an `<img>` with its `src` removed stops showing its picture, so the picture is
 * loaded into an image that is never in the page and drawn onto a canvas. Drawing a picture from another origin needs no CORS (it only
 * marks the canvas so its pixels cannot be read back, which nothing here does).
 */

export function setMediaSrc(el: HTMLMediaElement, url: string): void {
  el.src = url
  el.removeAttribute('src')
}

/** Clears a media element (pauses it and lets go of its link). */
export function clearMediaSrc(el: HTMLMediaElement): void {
  el.pause()
  el.removeAttribute('src')
  el.load()
}

/**
 * Loads `url` off-page and draws it onto `canvas`, covering it (as `object-fit: cover`). Resolves true when drawn, false when the
 * picture could not be loaded (the caller shows its placeholder).
 */
export function drawSignedImage(canvas: HTMLCanvasElement, url: string): Promise<boolean> {
  return new Promise((resolve) => {
    const img = new Image()
    img.decoding = 'async'
    img.onload = () => {
      const ctx = canvas.getContext('2d')
      if (ctx === null || img.naturalWidth === 0 || img.naturalHeight === 0) {
        resolve(false)
        return
      }
      const w = canvas.width
      const h = canvas.height
      const scale = Math.max(w / img.naturalWidth, h / img.naturalHeight)
      const dw = img.naturalWidth * scale
      const dh = img.naturalHeight * scale
      ctx.clearRect(0, 0, w, h)
      ctx.drawImage(img, (w - dw) / 2, (h - dh) / 2, dw, dh)
      resolve(true)
    }
    img.onerror = () => resolve(false)
    img.src = url
  })
}
