import { describe, expect, it } from 'vitest'
import { syncNeeded } from './syncNeeded'

describe('syncNeeded', () => {
  it('is true only when the read says so', () => {
    expect(syncNeeded({ data: { attributes: { sync: { needed: true } } } })).toBe(true)
    expect(syncNeeded({ data: { attributes: { sync: { needed: false } } } })).toBe(false)
    expect(syncNeeded({ data: { attributes: {} } })).toBe(false)
    expect(syncNeeded(null)).toBe(false)
  })
})
