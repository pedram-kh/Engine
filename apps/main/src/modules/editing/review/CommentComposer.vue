<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — writing a comment (frame 15's composer): the moment it is pinned to (the player's time when paused), the text with
 * its 2000-character counter, an optional drawing (the page owns the shapes; this only shows how many and sends them), and Send.
 * The request id is kept until the server answers yes, so a retry after a lost answer never makes the comment twice. A refusal is
 * shown in plain words and the text is kept.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  EDITING_COMMENT_LIMITS,
  type EditingComment,
  type EditingDrawingShape,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { newRequestId } from '@/modules/editing/jobView'
import { formatTimecode, toDrawing } from '@/modules/editing/review/reviewMath'

const props = defineProps<{
  agencyId: string
  versionId: string
  atMs: number
  paused: boolean
  shapes: readonly EditingDrawingShape[]
  /** Drawing offered here (a computer, and allowed); false hides the toggle. */
  canDraw: boolean
}>()
const drawMode = defineModel<boolean>('drawMode', { default: false })
const emit = defineEmits<{ sent: [comment: EditingComment] }>()

const { t } = useI18n()

const body = ref('')
const sending = ref(false)
const error = ref<string | null>(null)
let requestId = newRequestId()

const tooLong = computed(() => body.value.length > EDITING_COMMENT_LIMITS.length)
const canSend = computed(
  () => props.paused && body.value.trim() !== '' && !tooLong.value && !sending.value,
)

async function send(): Promise<void> {
  if (!canSend.value) return
  sending.value = true
  error.value = null
  try {
    const comment = await editingApi.addComment(props.agencyId, props.versionId, {
      at_ms: props.atMs,
      body: body.value.trim(),
      drawing: toDrawing(props.shapes),
      request_id: requestId,
    })
    body.value = ''
    requestId = newRequestId()
    drawMode.value = false
    emit('sent', comment)
  } catch (e) {
    error.value = t(editingErrorKey(e))
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div class="comment-composer" data-test="review-composer">
    <div class="comment-composer__head">
      <span class="comment-composer__time" data-test="review-composer-time">{{
        formatTimecode(atMs)
      }}</span>
      <span class="comment-composer__hint">{{
        paused
          ? t('app.editing.review.composer.pinned')
          : t('app.editing.review.composer.pauseFirst')
      }}</span>
    </div>
    <v-textarea
      v-model="body"
      rows="2"
      auto-grow
      density="compact"
      variant="outlined"
      hide-details="auto"
      :counter="EDITING_COMMENT_LIMITS.length"
      :error="tooLong"
      :label="t('app.editing.review.composer.label')"
      data-test="review-composer-input"
      @keydown.meta.enter="send"
      @keydown.ctrl.enter="send"
    />
    <div class="comment-composer__actions">
      <v-btn
        v-if="canDraw"
        size="small"
        :variant="drawMode ? 'tonal' : 'text'"
        :color="drawMode ? 'primary' : undefined"
        class="text-none"
        prepend-icon="mdi-draw"
        :aria-pressed="drawMode"
        data-test="review-composer-draw"
        @click="drawMode = !drawMode"
      >
        {{
          shapes.length > 0
            ? t('app.editing.review.composer.drawingCount', { n: shapes.length })
            : t('app.editing.review.composer.draw')
        }}
      </v-btn>
      <v-spacer />
      <v-btn
        size="small"
        color="primary"
        variant="flat"
        class="text-none"
        :loading="sending"
        :disabled="!canSend"
        data-test="review-composer-send"
        @click="send"
      >
        {{ t('app.editing.review.composer.send') }}
      </v-btn>
    </div>
    <p v-if="error" class="comment-composer__error" role="alert" data-test="review-composer-error">
      {{ error }}
    </p>
  </div>
</template>

<style scoped>
.comment-composer {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.comment-composer__head {
  display: flex;
  align-items: center;
  gap: 8px;
}
.comment-composer__time {
  font-family: 'Roboto Mono', ui-monospace, monospace;
  font-size: 12px;
  font-weight: 500;
  color: rgb(var(--v-theme-warning));
  background: rgba(var(--v-theme-warning), 0.14);
  border-radius: 5px;
  padding: 2px 7px;
}
.comment-composer__hint {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.comment-composer__actions {
  display: flex;
  align-items: center;
  gap: 8px;
}
.comment-composer__error {
  font-size: 12px;
  color: rgb(var(--v-theme-error));
  margin: 0;
}
</style>
