/** PL-6X.2 — the three agency bell rows of the portal's Team and Files pages open the brand page they are about. */
import { describe, expect, it } from 'vitest'

import { notificationDestination } from './templates'

describe('PL-6X.2 bell destinations', () => {
  it.each(['client_team.person_added', 'client_file.uploaded', 'file_request.fulfilled'])(
    '%s opens the brand page, taking the brand from the row\u2019s `brand_ulid`',
    (type) => {
      expect(notificationDestination(type)).toEqual({
        kind: 'route',
        name: 'brands.detail',
        params: { ulid: 'brand_ulid' },
      })
    },
  )
})
