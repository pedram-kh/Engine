<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — "Your decision on this ad" (frame 15's panel, in the agency's style): Approve, or Ask for changes with a note.
 * The note may be empty only when the version has at least one comment (the dialog says so, and the server refuses the same with
 * `editing.changes_need_comment`). A decision names the version it was made on; when a newer version arrived meanwhile the server
 * refuses with `editing.version_changed` and this panel says so and asks the page to load the new version.
 *
 * An approved ad is shown locked. An approved ad whose hook words changed is back in review (ruling of 2026-12-09): it is shown with
 * that reason, and the reviewer decides again on it.
 */
import { quoted } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  EDITING_COMMENT_LIMITS,
  type EditingReview,
  type EditingReviewAd,
  type EditingReviewVersion,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorCode, editingErrorKey } from '@/modules/editing/editingErrors'
import { formatDay } from '@/modules/editing/jobView'
import { changesBlocked } from '@catalyst/client-view/player'

const props = defineProps<{
  agencyId: string
  ad: EditingReviewAd
  version: EditingReviewVersion | null
  /** Live (not removed) comments on the version shown. */
  commentCount: number
}>()
const emit = defineEmits<{ decided: [review: EditingReview]; reload: [] }>()

const { t, locale } = useI18n()

const busy = ref<'approve' | 'changes' | null>(null)
const error = ref<string | null>(null)
const versionChanged = ref(false)
const dialog = ref(false)
const note = ref('')

const latest = computed(() => props.ad.decisions[0] ?? null)
const approved = computed(() => props.ad.state === 'approved')
/** Approved, then the hook words changed: back in review for the agency (ruling of 2026-12-09). */
const backForHook = computed(
  () =>
    props.ad.state === 'in_review' &&
    props.ad.changed_since_upload &&
    latest.value?.decision === 'approved',
)
const onCurrent = computed(
  () => props.version !== null && props.version.id === props.ad.current_version,
)
const canDecide = computed(() => props.ad.can.decide && onCurrent.value)
const blocked = computed(() => changesBlocked(note.value, props.commentCount))
const noteTooLong = computed(() => note.value.length > EDITING_COMMENT_LIMITS.length)

function who(d: { decided_by: { name: string } | null }): string {
  return d.decided_by?.name ?? t('app.editing.thread.former')
}

function day(at: string | null): string {
  return formatDay(at === null ? null : at.slice(0, 10), locale.value) ?? ''
}

async function decide(kind: 'approve' | 'changes'): Promise<void> {
  const v = props.version
  if (v === null || busy.value !== null) return
  busy.value = kind
  error.value = null
  versionChanged.value = false
  try {
    const review =
      kind === 'approve'
        ? await editingApi.approve(props.agencyId, props.ad.id, v.id)
        : await editingApi.askForChanges(
            props.agencyId,
            props.ad.id,
            v.id,
            note.value.trim() === '' ? null : note.value.trim(),
          )
    dialog.value = false
    note.value = ''
    emit('decided', review)
  } catch (e) {
    dialog.value = false
    if (editingErrorCode(e) === 'editing.version_changed') {
      versionChanged.value = true
      emit('reload')
    } else {
      error.value = t(editingErrorKey(e))
    }
  } finally {
    busy.value = null
  }
}
</script>

<template>
  <section class="decision" data-test="review-decision" :data-state="ad.state">
    <h3 class="decision__title">{{ t('app.editing.review.decision.title') }}</h3>

    <p
      v-if="versionChanged"
      class="decision__note decision__note--warn"
      role="alert"
      data-test="review-decision-version-changed"
    >
      {{ t('app.editing.review.decision.versionChanged') }}
    </p>

    <div v-if="approved" class="decision__locked" data-test="review-decision-locked">
      <v-icon icon="mdi-lock-outline" size="16" />
      <span>
        {{
          latest !== null && latest.decision === 'approved'
            ? t('app.editing.review.decision.approvedBy', {
                v: latest.version_number ?? '?',
                name: who(latest),
                day: day(latest.created_at),
              })
            : t('app.editing.review.decision.approved')
        }}
      </span>
    </div>

    <template v-else>
      <p
        v-if="backForHook"
        class="decision__note decision__note--warn"
        data-test="review-decision-hook-changed"
      >
        {{ t('app.editing.review.decision.hookChanged') }}
      </p>
      <p
        v-else-if="latest !== null && latest.decision === 'changes_requested'"
        class="decision__note"
        data-test="review-decision-last-changes"
      >
        {{
          t(
            // PL-8 walk R.6.17 (F17): the client asked; the agency person sent it to the editor.
            latest.from_client === true
              ? 'app.editing.client.fromClient'
              : 'app.editing.review.decision.changesBy',
            {
              v: latest.version_number ?? '?',
              name: who(latest),
              day: day(latest.created_at),
            },
          )
        }}
        <span v-if="latest.note" class="decision__quote">{{ quoted(latest.note) }}</span>
      </p>

      <div v-if="canDecide" class="decision__buttons">
        <v-btn
          variant="outlined"
          color="success"
          class="text-none"
          prepend-icon="mdi-check"
          :loading="busy === 'approve'"
          :disabled="busy !== null"
          data-test="review-approve"
          @click="decide('approve')"
        >
          {{ t('app.editing.review.decision.approve') }}
        </v-btn>
        <v-btn
          variant="flat"
          color="warning"
          class="text-none"
          prepend-icon="mdi-pencil-outline"
          :disabled="busy !== null"
          data-test="review-ask-changes"
          @click="dialog = true"
        >
          {{ t('app.editing.review.decision.askChanges') }}
        </v-btn>
      </div>
      <p
        v-else-if="!onCurrent && version !== null"
        class="decision__note"
        data-test="review-decision-old"
      >
        {{ t('app.editing.review.decision.onlyCurrent') }}
      </p>
      <p v-else class="decision__note" data-test="review-decision-not-now">
        {{
          ad.state === 'changes_requested'
            ? t('app.editing.review.decision.waitingEditor')
            : t('app.editing.review.decision.notNow')
        }}
      </p>
    </template>

    <p
      v-if="error"
      class="decision__note decision__note--error"
      role="alert"
      data-test="review-decision-error"
    >
      {{ error }}
    </p>

    <v-dialog v-model="dialog" max-width="480">
      <v-card data-test="review-changes-dialog">
        <v-card-title class="text-h6">{{
          t('app.editing.review.decision.dialogTitle')
        }}</v-card-title>
        <v-card-text>
          <v-textarea
            v-model="note"
            rows="3"
            auto-grow
            variant="outlined"
            density="compact"
            :counter="EDITING_COMMENT_LIMITS.length"
            :error="noteTooLong"
            :label="t('app.editing.review.decision.noteLabel')"
            data-test="review-changes-note"
          />
          <p class="decision__hint" data-test="review-changes-hint">
            {{
              commentCount > 0
                ? t('app.editing.review.decision.noteOptional', { n: commentCount })
                : t('app.editing.review.decision.noteNeeded')
            }}
          </p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn
            class="text-none"
            variant="text"
            data-test="review-changes-cancel"
            @click="dialog = false"
          >
            {{ t('app.editing.review.comments.cancel') }}
          </v-btn>
          <v-btn
            class="text-none"
            color="warning"
            variant="flat"
            :loading="busy === 'changes'"
            :disabled="blocked || noteTooLong || busy !== null"
            data-test="review-changes-send"
            @click="decide('changes')"
          >
            {{ t('app.editing.review.decision.send') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.decision {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.decision__title {
  font-size: 14px;
  font-weight: 600;
  margin: 0;
}
.decision__buttons {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}
.decision__locked {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  padding: 10px 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-success), 0.12);
  color: rgb(var(--v-theme-success));
}
.decision__note {
  font-size: 13px;
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
}
.decision__note--warn {
  padding: 10px 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-warning), 0.12);
  color: rgb(var(--v-theme-on-surface));
}
.decision__note--error {
  color: rgb(var(--v-theme-error));
}
.decision__quote {
  display: block;
  margin-top: 4px;
  font-style: italic;
  white-space: pre-wrap;
}
.decision__hint {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
  margin: 4px 0 0;
}
</style>
