/**
 * Staging phone build 7 (2026-12-15): the two servers a creator phone build can talk to.
 *
 * Read by `check-native-bundle.mjs` (the built bundle) and `firebase-project.mjs` (the
 * Firebase file in the iOS project). The addresses and project ids are public names, not
 * secrets: the API addresses are recorded in `docs/runbooks/deploy-log.md` (production:
 * the AH-103 entry, 2026-10-13; staging: the first staging deployment, 2026-12-07), and the
 * Firebase project ids there too (production: TestFlight 1.0.0 (1); staging: FCM_PROJECT_ID).
 */

export const NATIVE_TARGETS = {
  production: {
    apiBaseUrl: 'https://platform-api.catalyst-growth.com/api/v1',
    apiHost: 'platform-api.catalyst-growth.com',
    firebaseProjectId: 'catalyst-production-c28e9',
  },
  staging: {
    apiBaseUrl: 'https://api-stage.engine-c.com/api/v1',
    apiHost: 'api-stage.engine-c.com',
    firebaseProjectId: 'catalyst-staging-2eba3',
  },
}

/** `staging` -> `production` and back. */
export function otherTarget(name) {
  return name === 'staging' ? 'production' : 'staging'
}
