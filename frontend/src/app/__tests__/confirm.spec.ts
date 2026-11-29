import { describe, expect, it } from 'vitest'

import { ApiProblem } from '@/api/problem'

import { confirmOpen, settleConfirmation, withConfirmation } from '../confirm'

const required = () => new ApiProblem(403, 'confirmation_required', 'Please confirm it is you')

describe('withConfirmation', () => {
  it('asks the user to confirm, then retries the action once', async () => {
    let calls = 0
    const result = withConfirmation(async () => {
      calls++
      if (calls === 1) throw required()
      return 'created'
    })
    await Promise.resolve()
    await Promise.resolve()
    expect(confirmOpen.value).toBe(true)
    settleConfirmation(true)
    expect(await result).toBe('created')
    expect(calls).toBe(2)
  })

  it('gives up quietly when the user cancels, and passes other errors on', async () => {
    const cancelled = withConfirmation(async () => { throw required() })
    await Promise.resolve()
    await Promise.resolve()
    settleConfirmation(false)
    expect(await cancelled).toBeNull()
    await expect(withConfirmation(async () => { throw new ApiProblem(500, 'internal_error', 'Boom') })).rejects.toThrow('Boom')
  })
})
