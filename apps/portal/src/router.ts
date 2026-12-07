import { createRouter, createWebHistory } from 'vue-router'

import { portalApi } from '@/api/portalApi'
import { session } from '@/stores/session'

export const KEY_PATTERN = /^[a-hjkmnp-z2-9]{16}$/

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/b/:key', name: 'sign-in', component: () => import('@/pages/SignInPage.vue') },
    { path: '/b/:key/code', name: 'code', component: () => import('@/pages/CodePage.vue') },
    { path: '/b/:key/home', name: 'home', component: () => import('@/pages/HomePage.vue') },
    { path: '/b/:key/team', name: 'team', component: () => import('@/pages/TeamPage.vue') },
    { path: '/b/:key/files', name: 'files', component: () => import('@/pages/FilesPage.vue') },
    {
      path: '/b/:key/questionnaire/:section?',
      name: 'questionnaire',
      component: () => import('@/pages/QuestionnairePage.vue'),
    },
    { path: '/b/:key/w/:wave', name: 'wave', component: () => import('@/pages/WavePage.vue') },
    {
      path: '/:pathMatch(.*)*',
      name: 'unavailable',
      component: () => import('@/pages/UnavailablePage.vue'),
    },
  ],
})

router.beforeEach(async (to) => {
  if (to.name === 'unavailable') return true
  const key = String(to.params['key'] ?? '')
  // A key of the wrong shape is the same neutral page as everything else that is not available.
  if (!KEY_PATTERN.test(key))
    return { name: 'unavailable', params: { pathMatch: [''] }, replace: true }

  if (
    to.name === 'home' ||
    to.name === 'wave' ||
    to.name === 'questionnaire' ||
    to.name === 'team' ||
    to.name === 'files'
  ) {
    const person = await portalApi.me().catch(() => null)
    if (person === null) {
      session.person = null
      return { name: 'sign-in', params: { key }, query: { ended: '1' }, replace: true }
    }
    session.person = person
    // Signed in on another brand's address: show the person's own brand, never another brand under this link.
    if (person.portalKey !== '' && person.portalKey !== key)
      return { name: 'home', params: { key: person.portalKey }, replace: true }
    return true
  }

  if (to.name === 'sign-in' && to.query['ended'] === undefined) {
    // Remembered on reload: a live session goes straight in.
    const person = await portalApi.me().catch(() => null)
    if (person !== null) {
      session.person = person
      return {
        name: 'home',
        params: { key: person.portalKey !== '' ? person.portalKey : key },
        replace: true,
      }
    }
  }
  if (to.name === 'code' && session.pendingEmail === '')
    return { name: 'sign-in', params: { key }, replace: true }
  return true
})
