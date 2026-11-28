import { afterEach, describe, expect, it } from 'vitest'

import { applyTheme } from '../applyTheme'

afterEach(() => {
  document.documentElement.removeAttribute('style')
  localStorage.clear()
})

describe('applyTheme', () => {
  it('applies a valid brand colour to the primary tokens', () => {
    applyTheme({ primary: '#ff5500', default_mode: 'light' })
    expect(document.documentElement.style.getPropertyValue('--primary')).toBe('#ff5500')
    expect(document.documentElement.style.getPropertyValue('--ring')).toBe('#ff5500')
  })

  it('ignores anything that is not a plain #rrggbb colour (no CSS injection)', () => {
    applyTheme({ primary: 'red;}body{display:none', default_mode: 'light' })
    expect(document.documentElement.style.getPropertyValue('--primary')).toBe('')
  })
})
