<script setup lang="ts">
/**
 * PL-8 Session B (j, R.5.15 (5)) — one list holds the brand's comments and the agency's replies. Brand people appear by name, agency
 * people as "first name · agency name" (the server's label), never an editor. A brand comment not yet sent with a Submit is marked
 * "Not sent yet"; its author can edit or remove it until then. A click on a comment's time seeks the player.
 */
import { formatTimecode } from '@catalyst/client-view/player'
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { adsApi, newRequestId, type AdComment, type AdCommentRow } from '@/api/adsApi'
import { adsErrorKey } from '@/ads/portalPlayerApi'

defineProps<{ comments: AdComment[] }>()
const emit = defineEmits<{ seek: [ms: number]; changed: [] }>()
const { t } = useI18n()

const replyTo = ref<string | null>(null)
const replyBody = ref('')
const editing = ref<string | null>(null)
const editBody = ref('')
const busy = ref(false)
const failure = ref<string | null>(null)
const requestIds = reactive<Record<string, string>>({})

function who(r: AdCommentRow): string {
  return (
    r.author.name ??
    (r.author.kind === 'client' ? t('ads.conversation.formerClient') : t('ads.yourAgency'))
  )
}

async function run(job: () => Promise<unknown>): Promise<void> {
  busy.value = true
  failure.value = null
  try {
    await job()
    emit('changed')
  } catch (e) {
    failure.value = adsErrorKey(e)
  } finally {
    busy.value = false
  }
}

function sendReply(c: AdComment): Promise<void> {
  const id = (requestIds[c.id] ??= newRequestId())
  return run(async () => {
    await adsApi.reply(c.id, replyBody.value.trim(), id)
    delete requestIds[c.id]
    replyBody.value = ''
    replyTo.value = null
  })
}
function startEdit(r: AdCommentRow): void {
  editing.value = r.id
  editBody.value = r.body ?? ''
}
function saveEdit(r: AdCommentRow & { drawing?: unknown }): Promise<void> {
  return run(async () => {
    await adsApi.edit(r.id, editBody.value.trim(), r.drawing ?? null)
    editing.value = null
  })
}
function remove(r: AdCommentRow): Promise<void> {
  return run(() => adsApi.remove(r.id))
}
</script>

<template>
  <div class="conv" data-test="ads-conversation">
    <p v-if="comments.length === 0" class="conv__empty" data-test="ads-conversation-empty">
      {{ t('ads.conversation.empty') }}
    </p>
    <article
      v-for="c in comments"
      :key="c.id"
      class="conv__item"
      :data-test="`ads-comment-${c.id}`"
    >
      <header class="conv__head">
        <span class="conv__who">{{ who(c) }}</span>
        <span v-if="c.author.kind === 'agency'" class="conv__badge">{{
          t('ads.conversation.agency')
        }}</span>
        <span
          v-if="c.draft && !c.removed"
          class="conv__draft"
          :data-test="`ads-comment-draft-${c.id}`"
          >{{ t('ads.conversation.notSent') }}</span
        >
      </header>
      <div class="conv__marks">
        <button
          type="button"
          class="conv__time"
          :data-test="`ads-comment-time-${c.id}`"
          @click="emit('seek', c.at_ms)"
        >
          {{ formatTimecode(c.at_ms) }}
        </button>
        <span v-if="c.drawing" class="conv__drawing"
          ><v-icon icon="mdi-draw" size="13" /> {{ t('ads.conversation.drawing') }}</span
        >
      </div>
      <p v-if="c.removed" class="conv__removed">{{ t('ads.conversation.removed') }}</p>
      <template v-else-if="editing === c.id">
        <v-textarea
          v-model="editBody"
          rows="2"
          auto-grow
          density="compact"
          variant="outlined"
          hide-details
        />
        <div class="conv__actions">
          <v-btn size="small" variant="text" class="text-none" @click="editing = null">{{
            t('ads.cancel')
          }}</v-btn>
          <v-btn
            size="small"
            color="primary"
            variant="flat"
            class="text-none"
            :loading="busy"
            :disabled="editBody.trim() === ''"
            :data-test="`ads-comment-save-${c.id}`"
            @click="saveEdit(c)"
            >{{ t('ads.save') }}</v-btn
          >
        </div>
      </template>
      <p v-else class="conv__body">{{ c.body }}</p>

      <div v-for="r in c.replies" :key="r.id" class="conv__reply" :data-test="`ads-reply-${r.id}`">
        <header class="conv__head">
          <span class="conv__who">{{ who(r) }}</span>
          <span v-if="r.author.kind === 'agency'" class="conv__badge">{{
            t('ads.conversation.agency')
          }}</span>
          <span v-if="r.draft && !r.removed" class="conv__draft">{{
            t('ads.conversation.notSent')
          }}</span>
        </header>
        <p v-if="r.removed" class="conv__removed">{{ t('ads.conversation.removed') }}</p>
        <p v-else class="conv__body">{{ r.body }}</p>
        <div v-if="r.can.delete" class="conv__actions conv__actions--left">
          <v-btn size="x-small" variant="text" class="text-none" @click="remove(r)">{{
            t('ads.conversation.delete')
          }}</v-btn>
        </div>
      </div>

      <div v-if="!c.removed && editing !== c.id" class="conv__actions conv__actions--left">
        <v-btn
          v-if="c.can.reply"
          size="x-small"
          variant="text"
          color="primary"
          class="text-none"
          :data-test="`ads-comment-reply-${c.id}`"
          @click="replyTo = replyTo === c.id ? null : c.id"
          >{{ t('ads.conversation.reply') }}</v-btn
        >
        <v-btn
          v-if="c.can.edit"
          size="x-small"
          variant="text"
          class="text-none"
          :data-test="`ads-comment-edit-${c.id}`"
          @click="startEdit(c)"
          >{{ t('ads.conversation.edit') }}</v-btn
        >
        <v-btn
          v-if="c.can.delete"
          size="x-small"
          variant="text"
          class="text-none"
          :data-test="`ads-comment-delete-${c.id}`"
          @click="remove(c)"
          >{{ t('ads.conversation.delete') }}</v-btn
        >
      </div>
      <div v-if="replyTo === c.id" class="conv__replybox">
        <v-textarea
          v-model="replyBody"
          :label="t('ads.conversation.replyLabel')"
          rows="2"
          auto-grow
          density="compact"
          variant="outlined"
          hide-details
          :data-test="`ads-comment-replybox-${c.id}`"
        />
        <div class="conv__actions">
          <v-btn
            size="small"
            color="primary"
            variant="flat"
            class="text-none"
            :loading="busy"
            :disabled="replyBody.trim() === ''"
            :data-test="`ads-comment-replysend-${c.id}`"
            @click="sendReply(c)"
            >{{ t('ads.conversation.reply') }}</v-btn
          >
        </div>
      </div>
    </article>
    <p
      v-if="failure"
      class="text-error text-body-2"
      role="alert"
      data-test="ads-conversation-error"
    >
      {{ t(failure) }}
    </p>
  </div>
</template>

<style scoped>
.conv {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.conv__empty {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
.conv__item {
  padding: 12px 14px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.conv__head {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.conv__who {
  font-size: 13px;
  font-weight: 500;
}
.conv__badge {
  padding: 0 6px;
  border-radius: 4px;
  font-size: 11px;
  background: rgba(var(--v-theme-success), 0.14);
  color: rgb(var(--v-theme-success));
}
.conv__draft {
  padding: 0 6px;
  border-radius: 4px;
  font-size: 11px;
  background: rgba(var(--v-theme-on-surface), 0.08);
  color: rgb(var(--v-theme-on-surface-variant));
}
.conv__marks {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 6px 0;
}
.conv__time {
  padding: 1px 6px;
  border: 0;
  border-radius: 5px;
  background: rgba(var(--v-theme-warning), 0.14);
  color: rgb(var(--v-theme-warning));
  font-family: 'Roboto Mono', ui-monospace, monospace;
  font-size: 12px;
  cursor: pointer;
}
.conv__drawing {
  font-size: 12px;
  color: rgb(var(--v-theme-error));
}
.conv__body,
.conv__removed {
  margin: 0;
  font-size: 14px;
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.conv__removed {
  font-style: italic;
  color: rgb(var(--v-theme-text-tertiary));
}
.conv__reply {
  margin-top: 10px;
  padding: 8px 10px;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.conv__actions {
  display: flex;
  justify-content: flex-end;
  gap: 4px;
  margin-top: 6px;
}
.conv__actions--left {
  justify-content: flex-start;
}
.conv__replybox {
  margin-top: 8px;
}
</style>
