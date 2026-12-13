/**
 * PL-9.1 — the AI spending limits. `layout: 'admin'` + mandatory-MFA guards, like every admin page. The menu entry is drawn only while
 * `features.ai` is on; the address itself stays, and the page then says that AI is switched off.
 */

import type { RouteRecordRaw } from 'vue-router'

const adminGuards = ['requireAuth', 'requireMfaEnrolled'] as const

export const aiLimitsRoutes: RouteRecordRaw[] = [
  {
    path: '/ai-limits',
    name: 'app.ai-limits',
    component: () => import('@/modules/ai-limits/pages/AiLimitsPage.vue'),
    meta: { layout: 'admin', guards: adminGuards },
  },
]
