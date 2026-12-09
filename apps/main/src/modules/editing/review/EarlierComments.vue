<script setup lang="ts">
/**
 * PL-7.3 walk, ruling C2 — under the current version's comments, the comments of the IMMEDIATELY earlier version only, folded and
 * read only: "Comments from V1: 3, 2 done", with their replies and the editor's ticks (shown, not changeable). Clicking one moves the
 * CURRENT version's player to that moment and shows its drawing as a ghost labelled as the earlier version's (the page passes the
 * ghost to the player). The comments are fetched once per earlier version (`versions/{v}/comments`, both sides may read it).
 * Nothing is drawn when the earlier version has no comment.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingComment } from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import CommentList from '@/modules/editing/review/CommentList.vue'

const props = defineProps<{
  agencyId: string | null
  /** The immediately earlier version, or null (then nothing is shown). */
  version: { id: string; number: number } | null
  activeId: string | null
}>()
const emit = defineEmits<{ jump: [comment: EditingComment, versionNumber: number] }>()

const { t } = useI18n()

const comments = ref<EditingComment[]>([])
const open = ref(false)
const loadedFor = ref<string | null>(null)

const live = computed(() => comments.value.filter((c) => !c.removed))
const done = computed(() => live.value.filter((c) => c.done).length)

async function load(): Promise<void> {
  const v = props.version
  comments.value = []
  open.value = false
  loadedFor.value = null
  if (v === null || props.agencyId === null) return
  try {
    const got = (await editingApi.versionComments(props.agencyId, v.id)).comments
    if (props.version?.id === v.id) {
      comments.value = got
      loadedFor.value = v.id
    }
  } catch {
    comments.value = []
  }
}

watch(() => [props.version?.id, props.agencyId], load, { immediate: true })
</script>

<template>
  <section
    v-if="version !== null && loadedFor === version.id && live.length > 0"
    class="earlier"
    data-test="earlier-comments"
  >
    <button
      type="button"
      class="earlier__head"
      :aria-expanded="open"
      data-test="earlier-comments-toggle"
      @click="open = !open"
    >
      <v-icon :icon="open ? 'mdi-chevron-down' : 'mdi-chevron-right'" size="18" />
      <span>{{
        t('app.editing.review.earlier.title', { v: version.number, count: live.length, done })
      }}</span>
    </button>
    <div v-if="open" class="earlier__body">
      <p class="earlier__hint">
        {{ t('app.editing.review.earlier.hint', { v: version.number }) }}
      </p>
      <CommentList
        :comments="comments"
        :active-id="activeId"
        :busy-id="null"
        readonly
        bare
        test-prefix="earlier"
        @jump="(c: EditingComment) => emit('jump', c, version!.number)"
      />
    </div>
  </section>
</template>

<style scoped>
.earlier {
  border-top: 1px solid rgb(var(--v-theme-border-color));
  margin-top: 12px;
  padding-top: 8px;
}
.earlier__head {
  display: flex;
  align-items: center;
  gap: 4px;
  background: none;
  border: 0;
  padding: 4px 0;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  color: rgb(var(--v-theme-on-surface));
}
.earlier__hint {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
  margin: 4px 0 8px;
}
</style>
