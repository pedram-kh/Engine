import { questionActions } from '@catalyst/client-view'

import { commentsApi } from '@/api/questionnaireApi'

/** The portal's comments on a question: the shared panel's `actions`, fed by the portal's questionnaire comment calls. */
export const questionCommentsApi = { actions: questionActions(commentsApi, { side: 'client' }) }
