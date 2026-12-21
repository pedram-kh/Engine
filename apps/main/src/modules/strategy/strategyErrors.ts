/**
 * PL-2.1 — one reader for what the strategy API refuses with. A known `error.code` maps to a string in the
 * viewer's language; a 404 means the card (or the wave) was removed by someone else; anything else is the generic
 * "could not save". A field error the server attached to an input (a 422 validation) is read separately so the
 * dialog can show it on that input.
 */
import { ApiError, copyExceedsCapMeta, extractFieldErrors } from '@catalyst/api-client'

type Translate = (key: string, named?: Record<string, unknown>, plural?: number) => string

const CODE_KEYS: Record<string, string> = {
  'usp.max_reached': 'app.strategy.errors.uspMaxReached',
  'usp.order_mismatch': 'app.strategy.errors.uspOrderMismatch',
  'usp.in_use': 'app.strategy.errors.uspInUse',
  'persona.max_reached': 'app.strategy.errors.personaMaxReached',
  'persona.market_not_in_wave': 'app.strategy.errors.personaMarketNotInWave',
  'persona.code_taken': 'app.strategy.errors.personaCodeTaken',
  'persona.copy_invalid': 'app.strategy.errors.copyInvalid',
  'angle.already_linked': 'app.strategy.errors.angleAlreadyLinked',
  'angle.synced_read_only': 'app.strategy.errors.angleSyncedReadOnly',
  'strategy.conflict': 'app.strategy.errors.conflict',
  'concept.persona_invalid': 'app.strategy.errors.conceptPersonaInvalid',
  'concept.usp_mode_required': 'app.strategy.errors.conceptUspModeRequired',
  'concept.usp_invalid': 'app.strategy.errors.conceptUspInvalid',
  'concept.decision_invalid': 'app.strategy.errors.decisionInvalid',
  'concept.delete_failed': 'app.strategy.errors.conceptDeleteFailed',
  'concept.duplicate_failed': 'app.strategy.errors.conceptDuplicateFailed',
  'concept_image.invalid': 'app.strategy.errors.imageInvalid',
  'concept_image.unknown_upload': 'app.strategy.errors.imageUnknownUpload',
  'concept_image.already_completed': 'app.strategy.errors.imageAlreadyCompleted',
  'concept_image.delete_failed': 'app.strategy.errors.imageDeleteFailed',
  'link.invalid_url': 'app.strategy.errors.linkInvalidUrl',
  'concept_link.limit_count': 'app.strategy.errors.linkLimitCount',
  'wave.brand_archived': 'app.strategy.errors.brandArchived',
  'strategy.nothing_to_complete': 'app.strategy.errors.nothingToComplete',
  'note.thread_full': 'app.strategy.errors.noteThreadFull',
  'note.forbidden': 'app.strategy.errors.noteForbidden',
  'note.body_invalid': 'app.strategy.errors.noteBodyInvalid',
  'wave_creator.campaign_required': 'app.strategy.creators.errors.campaignRequired',
  'wave_creator.not_eligible': 'app.strategy.creators.errors.notEligible',
  'wave_creator.invite_again_first': 'app.strategy.creators.errors.inviteAgainFirst',
  'wave_creator.already_in_wave': 'app.strategy.creators.errors.alreadyInWave',
  'wave_creator.remove_blocked_in_work': 'app.strategy.creators.errors.removeBlockedInWork',
  'wave.campaign_already_linked': 'app.waves.errors.campaignAlreadyLinked',
  'wave.campaign_not_available': 'app.waves.errors.campaignNotAvailable',
  'script.status_changed': 'app.strategy.scripts.review.errors.statusChanged',
  'script.version_changed': 'app.strategy.scripts.review.errors.versionChanged',
  'script.status_move_refused': 'app.strategy.scripts.review.errors.moveRefused',
  'script.images_pending': 'app.strategy.scripts.review.errors.imagesPending',
  'wave_script.concept_required': 'app.strategy.scripts.concept.sendBlocked',
  'wave_script.concept_invalid': 'app.strategy.scripts.concept.errors.invalid',
  'wave_script.concept_locked': 'app.strategy.scripts.concept.errors.locked',
  'wave_script.conflict': 'app.strategy.errors.conflict',
  'wave_script.limit_reached': 'app.strategy.scripts.errors.limitReached',
  'wave_script.hooks_limit': 'app.strategy.scripts.errors.hooksLimit',
  'wave_script.restore_limit_reached': 'app.strategy.scripts.errors.restoreLimit',
  'wave_script.restore_creator_missing': 'app.strategy.scripts.errors.restoreCreatorMissing',
  'wave_script.last_hook': 'app.strategy.scripts.errors.lastHook',
  'wave_script.lines_limit': 'app.strategy.scripts.errors.linesLimit',
  'wave_script.broll_ceiling': 'app.strategy.scripts.errors.brollCeiling',
  'wave_script.language_not_in_market': 'app.strategy.scripts.errors.languageNotInMarket',
  'wave_script.language_limit': 'app.strategy.scripts.errors.languageLimit',
  'wave_script.order_mismatch': 'app.strategy.scripts.order.changedElsewhere',
  'wave_script.broll_gone': 'app.strategy.errors.conflict',
  'wave_script_line.deleted': 'app.strategy.scripts.lines.goneTitle',
  'wave_script_image.invalid': 'app.strategy.scripts.errors.imageFailed',
  'wave_script_image.unknown_upload': 'app.strategy.scripts.errors.imageFailed',
  'wave_script_image.already_completed': 'app.strategy.scripts.errors.imageFailed',
  'wave_script_image.copy_failed': 'app.strategy.scripts.errors.imageCopyFailed',
  'wave_script_image.delete_failed': 'app.strategy.scripts.errors.imageDeleteFailed',
  'wave_script_hook.deleted': 'app.strategy.scripts.hooks.goneTitle',
  'wave_creator.scripts_choice_required': 'app.strategy.scripts.errors.choiceRequired',
  // PL-6.1: why "not selected" was refused, in plain words.
  'not_selected.pending_application': 'app.strategy.creators.notSelected.rPending',
  'not_selected.no_assignment': 'app.strategy.creators.notSelected.rNoAssignment',
  'not_selected.wrong_state': 'app.strategy.creators.notSelected.rWrongState',
  'not_selected.in_work': 'app.strategy.creators.notSelected.rInWork',
  'not_selected.contract_attached': 'app.strategy.creators.notSelected.rContract',
  'not_selected.needs_confirmation': 'app.strategy.creators.notSelected.rNeedsConfirm',
  'not_selected.unavailable': 'app.strategy.creators.notSelected.rUnavailable',
  'not_selected.email': 'app.strategy.creators.notSelected.rUnavailable',
  // PL-6.2: sending the brief, in plain words.
  'handoff.not_found': 'app.strategy.errors.gone',
  'handoff.not_ready': 'app.strategy.handoff.errors.notReady',
  'handoff.already_sent': 'app.strategy.handoff.errors.alreadySent',
  'handoff.not_sent': 'app.strategy.handoff.errors.notSent',
  'handoff.declined': 'app.strategy.handoff.errors.declined',
  'handoff.exclusive_elsewhere': 'app.strategy.handoff.errors.exclusive',
  'handoff.warnings_unacknowledged': 'app.strategy.handoff.errors.warnings',
  'handoff.dates_out_of_order': 'app.strategy.handoff.dates.order',
  'handoff.date_in_the_past': 'app.strategy.handoff.dates.past',
  'handoff.script_has_no_text': 'app.strategy.handoff.errors.noText',
  'handoff.no_update_pending': 'app.strategy.handoff.errors.noUpdate',
  'handoff.resend_too_soon': 'app.strategy.handoff.errors.tooSoon',
  // PL-6.2 Q1: the client's answer is locked once the brief is sent (undo and "record on their behalf" are refused).
  'answer.locked_after_send': 'app.strategy.handoff.errors.locked',
  forbidden: 'app.strategy.errors.forbidden',
}

/** The i18n key that says, in plain words, why one creator was not changed (the codes the server puts in a result row). */
export function notSelectedReasonKey(code: string | null): string {
  return CODE_KEYS[code ?? ''] ?? 'app.strategy.creators.notSelected.rUnavailable'
}

/**
 * True when the server answered "not found": the card, the wave or the whole workspace is gone. A line that was deleted elsewhere
 * (404 with its own code) is NOT this: the script is still there, only that line is not.
 */
export function isGone(err: unknown): boolean {
  return (
    err instanceof ApiError &&
    err.status === 404 &&
    err.code !== 'wave_script_line.deleted' &&
    err.code !== 'wave_script_hook.deleted'
  )
}

/** True for a server-side validation answer (HTTP 422 with no rule code of ours). */
function hasFieldErrors(err: unknown): err is ApiError {
  return err instanceof ApiError && Object.keys(extractFieldErrors(err)).length > 0
}

export function strategyErrorMessage(err: unknown, t: Translate): string {
  if (isGone(err)) return t('app.strategy.errors.gone')
  if (err instanceof ApiError) {
    if (err.code === 'persona.copy_exceeds_cap') {
      const meta = copyExceedsCapMeta(err)
      return meta === null
        ? t('app.strategy.errors.copyExceedsCapPlain')
        : t('app.strategy.errors.copyExceedsCap', {
            target: meta.targetCount,
            copy: meta.copyCount,
            max: meta.max,
          })
    }
    const meta = err.details[0]?.meta
    const num = (k: string): number | null => {
      const v = meta?.[k]
      return typeof v === 'number' ? v : null
    }
    if (err.code === 'persona.in_use_by_concepts') {
      return t(
        'app.strategy.errors.personaInUseByConcepts',
        { count: num('count') ?? 0 },
        num('count') ?? 0,
      )
    }
    if (err.code === 'concept.in_use_by_scripts') {
      return t(
        'app.strategy.scripts.concept.errors.inUse',
        { count: num('count') ?? 0 },
        num('count') ?? 0,
      )
    }
    if (err.code === 'persona.in_use_by_creators') {
      return t(
        'app.strategy.creators.errors.personaInUse',
        { count: num('count') ?? 0 },
        num('count') ?? 0,
      )
    }
    if (err.code === 'wave_creator.cap_reached') {
      return t(
        meta?.['scope'] === 'wave'
          ? 'app.strategy.creators.errors.capWave'
          : 'app.strategy.creators.errors.capMarket',
        { max: num('max') ?? 30 },
      )
    }
    if (err.code === 'wave_creator.slot_code_taken') {
      const code = meta?.['code']
      return t('app.strategy.creators.errors.slotCodeTaken', {
        code: typeof code === 'string' ? code : '',
      })
    }
    if (err.code === 'wave_script.limit_reached') {
      return t('app.strategy.scripts.errors.limitReached', { max: num('max') ?? 3 })
    }
    if (err.code === 'wave_script.restore_limit_reached') {
      return t('app.strategy.scripts.errors.restoreLimit', { max: num('max') ?? 3 })
    }
    if (err.code === 'wave_script.hooks_limit') {
      return t('app.strategy.scripts.errors.hooksLimit', { max: num('max') ?? 6 })
    }
    if (err.code === 'wave_script.lines_limit') {
      return t('app.strategy.scripts.errors.linesLimit', { max: num('max') ?? 30 })
    }
    if (err.code === 'wave_script.language_limit') {
      return t('app.strategy.scripts.errors.languageLimit', { max: num('max') ?? 3 })
    }
    if (err.code === 'wave_script_image.limit_count') {
      return t('app.strategy.scripts.errors.imageLimitCount', { max: num('max') ?? 10 })
    }
    if (err.code === 'wave_script_image.limit_bytes') {
      const mb = (n: number | null): number => Math.round((n ?? 0) / (1024 * 1024))
      return t('app.strategy.scripts.errors.imageLimitBytes', {
        max: mb(num('max_bytes') ?? 300 * 1024 * 1024),
      })
    }
    if (err.code === 'wave_creator.scripts_choice_required') {
      return t('app.strategy.scripts.errors.choiceRequired', { count: num('scripts') ?? 0 })
    }
    if (err.code === 'concept.market_full') {
      return t('app.strategy.errors.conceptMarketFull', { max: num('max') ?? 30 })
    }
    if (err.code === 'concept_image.limit_count') {
      return t('app.strategy.errors.imageLimitCount', {
        used: num('used') ?? 10,
        max: num('max') ?? 10,
      })
    }
    if (err.code === 'concept_image.limit_bytes') {
      const mb = (n: number | null): number => Math.round((n ?? 0) / (1024 * 1024))
      return t('app.strategy.errors.imageLimitBytes', {
        used: mb(num('used_bytes')),
        max: mb(num('max_bytes') ?? 300 * 1024 * 1024),
      })
    }
    const key = CODE_KEYS[err.code]
    if (key !== undefined) return t(key)
  }
  return t('app.strategy.errors.saveFailed')
}

/** The first message per input name the server attached to a validation answer; `{}` for any other error. */
export function fieldErrorsOf(err: unknown): Record<string, string> {
  if (!hasFieldErrors(err)) return {}
  const out: Record<string, string> = {}
  for (const [field, messages] of Object.entries(extractFieldErrors(err))) {
    const first = messages?.[0]
    if (first !== undefined) out[field] = first
  }
  return out
}

/**
 * The text for the dialog's error line after a failed save: none when the server's field errors all land on an
 * input the dialog shows (the input carries them), otherwise the server's own words for a field the dialog has no
 * input for (a list line, say) or, for any other error, the mapped message.
 */
export function formErrorFor(
  err: unknown,
  fields: Record<string, string>,
  shown: readonly string[],
  t: Translate,
): string | null {
  const keys = Object.keys(fields)
  if (keys.length === 0) return strategyErrorMessage(err, t)
  const stray = keys.find((k) => !shown.includes(k))
  return stray === undefined ? null : (fields[stray] ?? strategyErrorMessage(err, t))
}
