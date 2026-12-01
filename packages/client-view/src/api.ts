import type {
  CvConcepts,
  CvCreator,
  CvHeader,
  CvMatrix,
  CvPersona,
  CvScript,
  CvSectioned,
  CvUsps,
} from './types'
import type { ClientViewActions } from './write'

/** A failed read. `status` 404 is the one fixed answer for "not shared (any more)"; 401 means the person's session ended. */
export class ClientViewError extends Error {
  constructor(readonly status: number) {
    super(`client view request failed with ${status}`)
  }
}

/** What an image is: a concept picture, a picture in a sent script, or a creator's photo. The host turns it into a request. */
export type CvImageSpec =
  | { kind: 'concept'; market: string; concept: string; image: string; thumbnail: boolean }
  | {
      kind: 'script'
      market: string
      creator: string
      script: string
      image: string
      thumbnail: boolean
    }
  | { kind: 'photo'; market: string; creator: string }

/** A loaded picture: where to draw it from, and how to let go of it. */
export interface CvLoadedImage {
  src: string
  release?: () => void
}

/**
 * Everything the views need from the outside. The portal answers it from its own routes and the agency's preview from the preview
 * routes; the views never know which. Every read rejects with {@link ClientViewError}.
 */
/** What a comments box needs: only the writes. The agency gives just these. */
export type CommentsApi = Pick<ClientViewApi, 'actions'>

export interface ClientViewApi {
  header(): Promise<CvHeader>
  usps(): Promise<CvSectioned<CvUsps>>
  personas(market: string): Promise<CvSectioned<CvPersona[]>>
  matrix(market: string): Promise<CvSectioned<CvMatrix>>
  concepts(market: string): Promise<CvConcepts>
  creators(market: string): Promise<CvCreator[]>
  script(market: string, creator: string, script: string): Promise<CvScript>
  /** Resolves with a source for an `<img>`; rejects with {@link ClientViewError} when it is not there (any more). */
  image(spec: CvImageSpec): Promise<CvLoadedImage>
  /**
   * PL-5.1: the writes (answers, comments). The portal supplies them; the agency's preview does not, and every control then shows
   * disabled with a "preview" label and nothing is ever sent.
   */
  actions?: ClientViewActions
}
