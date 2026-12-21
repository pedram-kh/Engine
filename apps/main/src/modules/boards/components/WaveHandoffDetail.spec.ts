/** Staging walk C12 — the board card's detail in four titled parts, each there only once it has something to say. */
import { describe, expect, it } from 'vitest'
import type { WaveCreatorHandoff } from '@catalyst/api-client'

import { mountWithApp } from '@/modules/waves/waveTestKit'
import WaveHandoffDetail from './WaveHandoffDetail.vue'

const DATES = { acknowledge_by: '2099-12-08', film_by: '2099-12-30', upload_by: '2100-01-01' }
const handoff = (over: Partial<WaveCreatorHandoff>): WaveCreatorHandoff =>
  ({ ready: true, reasons: [], state: 'acknowledged', dates: DATES, ...over }) as WaveCreatorHandoff
const place = { brand: 'B', wave: 'W' }
const mountIt = (props: object) =>
  mountWithApp(WaveHandoffDetail, { waveStatus: 'confirmed', ...props })

describe('WaveHandoffDetail', () => {
  it('Brief with its three dates, Footage, Ads from the editor, Ads with the client', async () => {
    const w = await mountIt({
      handoff: handoff({
        editing: [
          { job: 'J1', script: 'S1', script_number: 1, state: 'approved', editor: 'Mia' },
          { job: 'J2', script: 'S2', script_number: 2, state: 'pool', editor: null },
        ],
      }),
      place,
      adsClient: { state: 'approved', count: 3 },
    })
    expect(w.findAll('h3').map((x) => x.text())).toEqual([
      'Brief',
      'Footage',
      'Ads from the editor',
      'Ads with the client',
    ])
    expect(w.findAll('[data-test="board-card-drawer-wave-dates"] dt').map((x) => x.text())).toEqual(
      ['Acknowledge by', 'Film by', 'Upload by'],
    )
    expect(w.findAll('[data-test="board-card-drawer-wave-dates"] dd')).toHaveLength(3)
    // Two scripts: each line says which one.
    const editor = w.get('[data-test="board-card-drawer-part-editor"]').text()
    expect(editor).toContain('Script 1')
    expect(editor).toContain('Script 2')
    expect(w.get('[data-test="board-card-drawer-part-client"]').text()).toContain(
      'Approved by the client: 3 ads',
    )
    w.unmount()
  })

  it.each([
    [{ state: 'with_client', count: 1 }, 'Waiting for the client: 1 ad'],
    [{ state: 'changes', count: 2 }, 'Changes asked on 2 ads'],
  ])('ads with the client %j: "%s"', async (adsClient, text) => {
    const w = await mountIt({ handoff: handoff({}), place, adsClient })
    expect(w.get('[data-test="board-card-drawer-part-client"]').text()).toContain(text)
    w.unmount()
  })

  it('before the send: the brief alone', async () => {
    const w = await mountIt({ handoff: handoff({ state: 'not_sent', dates: undefined }), place })
    expect(w.findAll('h3').map((x) => x.text())).toEqual(['Brief'])
    w.unmount()
  })
})
