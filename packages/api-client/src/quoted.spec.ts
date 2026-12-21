import { describe, expect, it } from 'vitest'

import { quoted } from './quoted'

describe('quoted (staging walk B13)', () => {
  it('adds marks to a text that has none', () => {
    expect(quoted('Meeting at twelve')).toBe('“Meeting at twelve”')
    expect(quoted('  Meeting at twelve ')).toBe('“Meeting at twelve”')
  })
  it.each([
    '"Meeting at twelve"',
    '“Meeting at twelve”',
    '„Stretnutie o dvanástej“',
    '«Réunion à midi»',
    "'Meeting at twelve'",
    '“Really?” she said',
    'She said “really?”',
  ])('leaves %s alone', (text) => {
    expect(quoted(text)).toBe(text)
  })
  it('an apostrophe at one end, or marks in the middle, are not a pair', () => {
    expect(quoted('’Twas a long day')).toBe('“’Twas a long day”')
    expect(quoted('Say “hello” to lunch')).toBe('“Say “hello” to lunch”')
  })
  it('an empty text stays empty', () => {
    expect(quoted('   ')).toBe('')
  })
})
