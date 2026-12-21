/** Staging walk B12 — a list item is a box as tall as its text, and still one paragraph. */
import { afterEach, describe, expect, it } from 'vitest'

import { mountStrategy } from '../strategyTestKit'
import ListField from './ListField.vue'

afterEach(() => {
  document.body.innerHTML = ''
})

const mountList = (modelValue: string[]) =>
  mountStrategy(ListField, {
    modelValue,
    label: 'Emotional drivers',
    max: 6,
    maxLength: 200,
    testId: 'drivers',
    submitted: false,
  })
const LONG =
  'She wants lunch to be one decision less in a day that is already full of them, every day'

describe('ListField (staging walk B12)', () => {
  it('an item is a growing text box that holds the whole text', async () => {
    const w = await mountList([LONG])
    const item = w.get('[data-test="list-item"]')
    expect(item.find('input').exists()).toBe(false)
    expect((item.get('textarea').element as HTMLTextAreaElement).value).toBe(LONG)
    expect(item.classes()).toContain('v-textarea--auto-grow')
  })

  it('Enter adds no break; a pasted break becomes a space', async () => {
    const w = await mountList(['one'])
    const box = w.get('[data-test="list-item"] textarea').element as HTMLTextAreaElement
    const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })
    box.dispatchEvent(enter)
    expect(enter.defaultPrevented).toBe(true)
    // Control: another key is not stopped.
    const a = new KeyboardEvent('keydown', { key: 'a', bubbles: true, cancelable: true })
    box.dispatchEvent(a)
    expect(a.defaultPrevented).toBe(false)
    box.value = 'first\nsecond\r\nthird'
    box.dispatchEvent(new Event('input', { bubbles: true }))
    expect(w.emitted('update:modelValue')?.at(-1)).toEqual([['first second third']])
  })
})
