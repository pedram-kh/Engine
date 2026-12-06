/**
 * PL-6X.1: the questionnaire's fixed definition as the portal draws it. It mirrors `QuestionnaireDefinition.php` (keys, sections, kinds, who is
 * required, the options and the limits); `tests/unit/questionnaire.definition.spec.ts` reads the PHP file and fails when the two disagree.
 * The words (labels, hints, option names) are NOT here: they are strings (`cv.q.*`, in the shared client-view package).
 */
export type QKind = 'text' | 'single' | 'multi' | 'number' | 'people' | 'rows' | 'link' | 'file'

export interface QDef {
  key: string
  section: string
  kind: QKind
  required: boolean
  options?: readonly string[]
  details?: readonly string[]
  /** field => max characters (rows). */
  fields?: Readonly<Record<string, number>>
  /** characters (text, link), a number's largest value, the most rows (people, rows), the most picks (multi). */
  max: number
  maxFiles?: number
  allowOther?: boolean
}

export const SECTIONS = [
  'business',
  'goals',
  'audience',
  'voice',
  'product',
  'history',
  'proof',
  'access',
] as const
export type SectionKey = (typeof SECTIONS)[number]

export const OTHER_MAX = 120
export const FILES_PER_QUESTION = 10
export const MAX_FILE_BYTES = 314_572_800
/** The extensions a Client file may have (the server decides by the bytes at the end). */
export const FILE_EXTENSIONS = [
  'pdf',
  'docx',
  'xlsx',
  'jpg',
  'jpeg',
  'png',
  'gif',
  'webp',
  'zip',
] as const

const f = FILES_PER_QUESTION

export const QUESTIONS: readonly QDef[] = [
  { key: 'contact_primary', section: 'business', kind: 'people', required: true, max: 1 },
  { key: 'signoff_contacts', section: 'business', kind: 'people', required: true, max: 5 },
  { key: 'finance_contact', section: 'business', kind: 'people', required: true, max: 1 },
  {
    key: 'goal_primary',
    section: 'goals',
    kind: 'multi',
    required: true,
    options: ['sales', 'new_customers', 'app_installs', 'brand_awareness'],
    max: 4,
  },
  { key: 'cpa_target', section: 'goals', kind: 'number', required: true, max: 100000 },
  { key: 'roas_target', section: 'goals', kind: 'number', required: false, max: 1000 },
  {
    key: 'spend_range',
    section: 'goals',
    kind: 'single',
    required: true,
    options: ['lt_5k', '5k_15k', '15k_50k', '50k_150k', '150k_500k', 'gt_500k'],
    details: ['current', 'planned'],
    max: 1,
  },
  { key: 'audience_primary', section: 'audience', kind: 'text', required: true, max: 500 },
  { key: 'audience_secondary', section: 'audience', kind: 'text', required: false, max: 500 },
  { key: 'pain_point', section: 'audience', kind: 'text', required: true, max: 500 },
  { key: 'emotional_driver', section: 'audience', kind: 'text', required: true, max: 500 },
  { key: 'why_choose', section: 'audience', kind: 'text', required: true, max: 160 },
  {
    key: 'brand_feel',
    section: 'voice',
    kind: 'multi',
    required: true,
    options: ['bold', 'playful', 'premium', 'warm', 'authentic', 'minimal'],
    max: 3,
    allowOther: true,
  },
  {
    key: 'provocative',
    section: 'voice',
    kind: 'single',
    required: true,
    options: ['1', '2', '3', '4', '5'],
    max: 1,
  },
  { key: 'red_lines', section: 'voice', kind: 'text', required: true, max: 2000 },
  { key: 'guidelines_file', section: 'voice', kind: 'file', required: true, max: 0, maxFiles: f },
  { key: 'tone_file', section: 'voice', kind: 'file', required: false, max: 0, maxFiles: f },
  {
    key: 'products',
    section: 'product',
    kind: 'rows',
    required: true,
    fields: { name: 80, url_link: 500 },
    max: 10,
  },
  { key: 'core_benefit', section: 'product', kind: 'text', required: true, max: 500 },
  {
    key: 'usps',
    section: 'product',
    kind: 'rows',
    required: true,
    fields: { title: 40, explainer: 400 },
    max: 10,
  },
  { key: 'pricing', section: 'product', kind: 'text', required: true, max: 500 },
  { key: 'offers', section: 'product', kind: 'text', required: true, max: 500 },
  {
    key: 'objections',
    section: 'product',
    kind: 'rows',
    required: true,
    fields: { text: 200 },
    max: 3,
  },
  {
    key: 'channels',
    section: 'history',
    kind: 'multi',
    required: true,
    options: ['meta', 'tiktok', 'youtube', 'google', 'snapchat', 'influencer', 'other_channel'],
    max: 7,
  },
  { key: 'worked_best', section: 'history', kind: 'text', required: true, max: 2000 },
  { key: 'not_worked', section: 'history', kind: 'text', required: true, max: 2000 },
  { key: 'biggest_mistake', section: 'history', kind: 'text', required: true, max: 2000 },
  {
    key: 'proof_claims',
    section: 'proof',
    kind: 'text',
    required: true,
    max: 2000,
    maxFiles: f,
  },
  { key: 'legal_constraints', section: 'proof', kind: 'text', required: true, max: 2000 },
  { key: 'figma_access', section: 'access', kind: 'link', required: true, max: 500 },
  { key: 'existing_ads', section: 'access', kind: 'link', required: true, max: 500 },
  { key: 'imagery_links', section: 'access', kind: 'link', required: true, max: 500 },
  {
    key: 'brand_assets_file',
    section: 'access',
    kind: 'file',
    required: true,
    max: 0,
    maxFiles: f,
  },
  { key: 'meta_account_id', section: 'access', kind: 'text', required: true, max: 40 },
  { key: 'tiktok_account_id', section: 'access', kind: 'text', required: false, max: 40 },
]

export const BY_KEY: Readonly<Record<string, QDef>> = Object.fromEntries(
  QUESTIONS.map((q) => [q.key, q]),
)

export const inSection = (section: string): QDef[] => QUESTIONS.filter((q) => q.section === section)

/**
 * How a section is laid out (the frames): rows of one or two questions side by side, and the small headings between groups
 * (`upload`: "Please upload", `share`: "Please share", `access`: "Performance access" with the partner-ID block before the two ids).
 */
export type LayoutItem =
  | { heading: 'upload' | 'share' | 'performance' }
  | { partner: true }
  | { row: readonly string[] }

export const LAYOUT: Readonly<Record<SectionKey, readonly LayoutItem[]>> = {
  business: [
    { row: ['contact_primary'] },
    { row: ['signoff_contacts'] },
    { row: ['finance_contact'] },
  ],
  goals: [
    { row: ['goal_primary'] },
    { row: ['cpa_target', 'roas_target'] },
    { row: ['spend_range'] },
  ],
  audience: [
    { row: ['audience_primary'] },
    { row: ['audience_secondary'] },
    { row: ['pain_point', 'emotional_driver'] },
    { row: ['why_choose'] },
  ],
  voice: [
    { row: ['brand_feel'] },
    { row: ['provocative'] },
    { row: ['red_lines'] },
    { heading: 'upload' },
    { row: ['guidelines_file', 'tone_file'] },
  ],
  product: [
    { row: ['products'] },
    { row: ['core_benefit'] },
    { row: ['usps'] },
    { row: ['pricing', 'offers'] },
    { row: ['objections'] },
  ],
  history: [
    { row: ['channels'] },
    { row: ['worked_best'] },
    { row: ['not_worked'] },
    { row: ['biggest_mistake'] },
  ],
  proof: [{ row: ['proof_claims'] }, { row: ['legal_constraints'] }],
  access: [
    { heading: 'share' },
    { row: ['figma_access'] },
    { row: ['existing_ads'] },
    { row: ['imagery_links', 'brand_assets_file'] },
    { heading: 'performance' },
    { partner: true },
    { row: ['meta_account_id', 'tiktok_account_id'] },
  ],
}
