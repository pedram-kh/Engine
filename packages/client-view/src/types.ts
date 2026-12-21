/**
 * The exact payloads of the client routes (PL-4.2), as the API sends them: no key outside these lists is ever read. The same shapes come
 * from the portal's routes and from the agency's preview routes, because one builder answers both.
 */
export const SECTIONS = ['usps', 'personas', 'matrix', 'concepts', 'creators', 'scripts'] as const
export type SectionKey = (typeof SECTIONS)[number]

export type ColorKey = 'violet' | 'green' | 'blue' | 'amber' | 'teal' | 'pink' | string

/** PL-5.1: what the person (and the brand's others) answered on one item, and its comment counts. */
export interface CvAnswer {
  status: string
  answered_at: string
  copy: number | null
}

export interface CvHistoryEntry {
  status: string
  answered_at: string
  copy: number | null
  by: { kind: 'client' | 'agency'; name: string; mine: boolean; agency: string | null }
}

export interface CvCounts {
  open: number
  resolved: number
}

export interface CvFacts {
  answer: CvAnswer | null
  history: CvHistoryEntry[]
  comments: CvCounts
}

/** A section's answer next to its data (usps, personas, matrix). */
export interface CvSectioned<T> {
  data: T
  meta: CvFacts
}

export interface CvMarket {
  id: string
  code: string
  name: string
}

export interface CvHeaderSection {
  section: SectionKey
  shared: boolean
  count: number | null
  approved: number | null
  /**
   * Staging walk B4: the client's current decision on the WHOLE section (USPs, Personas, Messaging matrix); null when there is none or it was
   * undone, and always null for a section answered item by item. Absent from an API that is older than this page.
   */
  decision?: CvSectionDecision | null
}

export type CvSectionDecision = 'approved' | 'changes_requested'

export interface CvHeader {
  id: string
  name: string
  usps: {
    shared: boolean
    count: number | null
    approved: number | null
    decision?: CvSectionDecision | null
  }
  markets: Array<CvMarket & { sections: CvHeaderSection[] }>
}

export interface CvUsps {
  audience_title: string | null
  usps: Array<{
    id: string
    color_key: ColorKey
    position: number
    title: string
    explainer: string | null
  }>
}

export interface CvPersona {
  id: string
  slot: number
  color_key: ColorKey
  code: string
  title: string
  name: string
  pronoun: string
  summary: string | null
  core_job: string | null
  need: string | null
  drivers: string[]
  goals: string[]
  self_talk: string[]
  barriers: string[]
  angles: Array<{ usp_title: string; color_key: ColorKey; explanation: string | null }>
}

export interface CvMatrix {
  usps: Array<{ id: string; title: string; color_key: ColorKey; position: number }>
  personas: Array<{
    id: string
    slot: number
    color_key: ColorKey
    code: string
    title: string
    name: string
    summary: string | null
  }>
  cells: Array<{
    persona: string
    usp: string
    level: 'priority' | 'support' | 'low'
    message_line: string | null
  }>
}

export interface CvImageRef {
  id: string
  has_thumbnail: boolean
}

export type ConceptStatus = 'awaiting' | 'approved' | 'changes_requested'

export interface CvConcept extends CvFacts {
  id: string
  number: number
  /** The newest copy sent (answers belong to one copy). */
  copy: number
  changed_since_approval: boolean
  /** Staging walk C2: sent again after a change and not answered yet: when, the agency's name, and the fields that differ from the copy before. */
  updated?: { at: string; by: string; fields: string[] } | null
  title: string
  status: ConceptStatus
  decided_at: string | null
  persona: { code: string; title: string; color_key: ColorKey }
  funnel_stage: string | null
  funnel_note: string | null
  angle: string | null
  primary_message: string | null
  hook: string | null
  format_visual: string | null
  key_points: string[]
  cta: string | null
  usps: Array<{ title: string; color_key: ColorKey }>
  images: CvImageRef[]
  links: Array<{ url: string; title: string | null; domain: string }>
}

export interface CvConcepts {
  data: CvConcept[]
  meta: { total: number; approved: number }
}

export interface CvDecision {
  status: string
  decided_at: string
}

export interface CvCreator extends CvFacts {
  id: string
  slot_code: string
  name: string
  verified: boolean
  country_code: string | null
  region: string | null
  age: number | null
  primary_language: string | null
  categories: string[]
  persona: { code: string; title: string } | null
  example_links: Array<{ url: string; domain: string }>
  has_photo: boolean
  decision: CvDecision | null
  scripts: Array<{
    id: string
    number: number
    version: number
    sent_at: string
    decision: CvDecision | null
    answer: CvAnswer | null
    comments: CvCounts
  }>
}

export interface CvScript extends CvFacts {
  id: string
  number: number
  version: number
  sent_at: string
  creator_name: string
  languages: string[]
  /** The concept this script is made from, by the title of the copy the client has; null when the client does not have it. */
  concept?: { id: string; title: string } | null
  brief: {
    persona: { code: string; title: string; color_key: ColorKey } | null
    usps: Array<{ title: string; color_key: ColorKey; level: string }>
    angle: string | null
    duration_seconds: number | null
    setting: string | null
  }
  hooks: Array<{
    /** The hook's own id from the sent version; what a comment on it hangs on (null on a version sent before refs existed). */
    ref: string | null
    letter: string
    shot_type: string | null
    visual_description: string | null
    audio: Record<string, string>
    overlay: Record<string, string>
    images: CvImageRef[]
  }>
  lines: Array<{
    ref: string | null
    number: number
    cta: boolean
    shot_type: string | null
    visual_description: string | null
    texts: Record<string, string>
    broll: Array<{ code: string; shot_type: string | null; description: string }>
    images: CvImageRef[]
  }>
  decision: CvDecision | null
}
