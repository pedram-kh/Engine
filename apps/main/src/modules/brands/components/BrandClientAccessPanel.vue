<script setup lang="ts">
/**
 * PL-4.1 — the "Client access" panel on the brand page: the brand's people (name, email, status, last sign-in), the portal
 * link with "Copy link", and the actions. Rendered only while `features.portal` is on (the page mounts it from a one-item
 * `v-for`, so with the flag off the page gains no node, not even a comment).
 *
 * Admin and manager: Add person, Send email, Remove access (signs the person out at once), Give access back. Admin only:
 * Delete person (only after access was removed). Any agency role: the list and Copy link.
 *
 * No design frame exists for this panel; it is built from the Brand page's own card, panel and dialog styles.
 */
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { ApiError, formatDateTime } from '@catalyst/api-client'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { clientAccessApi } from '../api/clientAccess.api'
import type { ClientPersonResource } from '../api/clientAccess.api'

const props = defineProps<{
  agencyId: string
  brandId: string
  /** Admin or manager, and the brand is active. */
  canManage: boolean
  /** Agency admin. */
  canDelete: boolean
}>()

const { t, locale } = useI18n()

const people = ref<ClientPersonResource[]>([])

/** PL-6X.2: `[]` for everyone the agency added; one entry for a person a client added, with the inviter's name from the same list, or "former". */
function addedBy(p: ClientPersonResource): { name: string; former: boolean }[] {
  if (p.attributes.added_by_client !== true) return []
  const by = people.value.find((x) => x.id === p.attributes.invited_by)
  return [
    by === undefined ? { name: '', former: true } : { name: by.attributes.name, former: false },
  ]
}
const portalUrl = ref<string | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const actionError = ref<string | null>(null)
const busyId = ref<string | null>(null)

// F10: false only when the server itself has no portal address (a brand with no portal YET is a different, normal case).
const addressMissing = ref(false)
const addressMissingItems = computed<number[]>(() => (addressMissing.value ? [1] : []))

const addOpen = ref(false)
const addName = ref('')
const addEmail = ref('')
const addSubmitted = ref(false)
const adding = ref(false)
const addError = ref<string | null>(null)

const removeTarget = ref<ClientPersonResource | null>(null)
const deleteTarget = ref<ClientPersonResource | null>(null)
const confirming = ref(false)

const emailLooksValid = computed(() => /^\S+@\S+\.\S+$/.test(addEmail.value.trim()))
const nameError = computed(() =>
  addSubmitted.value && addName.value.trim() === ''
    ? t('app.clientAccess.errors.nameRequired')
    : '',
)
const emailError = computed(() =>
  addSubmitted.value && !emailLooksValid.value ? t('app.clientAccess.errors.emailInvalid') : '',
)

const CODE_KEYS: Record<string, string> = {
  'client_person.already_listed': 'app.clientAccess.errors.alreadyListed',
  'client_person.invalid': 'app.clientAccess.errors.emailInvalid',
  'client_person.too_many_invitations': 'app.clientAccess.errors.tooMany',
}

function messageFor(err: unknown): string {
  if (err instanceof ApiError) {
    const key = CODE_KEYS[err.code]
    if (key !== undefined) return t(key)
  }
  return t('app.clientAccess.errors.actionFailed')
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    const res = await clientAccessApi.list(props.agencyId, props.brandId)
    people.value = res.data
    portalUrl.value = res.meta.portal_url
    addressMissing.value = res.meta.portal_configured === false
  } catch {
    error.value = t('app.clientAccess.errors.loadFailed')
  } finally {
    loading.value = false
  }
}

function replace(person: ClientPersonResource): void {
  people.value = people.value.map((p) => (p.id === person.id ? person : p))
}

function openAdd(): void {
  addName.value = ''
  addEmail.value = ''
  addSubmitted.value = false
  addError.value = null
  addOpen.value = true
}

async function submitAdd(): Promise<void> {
  addSubmitted.value = true
  addError.value = null
  if (addName.value.trim() === '' || !emailLooksValid.value) return
  adding.value = true
  try {
    await clientAccessApi.add(props.agencyId, props.brandId, {
      name: addName.value.trim(),
      email: addEmail.value.trim(),
    })
    addOpen.value = false
    notice.value = t('app.clientAccess.notice.added')
    await load()
  } catch (err) {
    addError.value = messageFor(err)
  } finally {
    adding.value = false
  }
}

async function run(person: ClientPersonResource, call: () => Promise<void>): Promise<void> {
  busyId.value = person.id
  actionError.value = null
  notice.value = null
  try {
    await call()
  } catch (err) {
    actionError.value = messageFor(err)
  } finally {
    busyId.value = null
  }
}

function sendEmail(person: ClientPersonResource): Promise<void> {
  return run(person, async () => {
    replace((await clientAccessApi.resend(props.agencyId, props.brandId, person.id)).data)
    notice.value = t('app.clientAccess.notice.sent')
  })
}

function giveBack(person: ClientPersonResource): Promise<void> {
  return run(person, async () => {
    replace((await clientAccessApi.restore(props.agencyId, props.brandId, person.id)).data)
    notice.value = t('app.clientAccess.notice.restored')
  })
}

async function confirmRemove(): Promise<void> {
  const target = removeTarget.value
  if (target === null) return
  confirming.value = true
  await run(target, async () => {
    replace((await clientAccessApi.removeAccess(props.agencyId, props.brandId, target.id)).data)
    notice.value = t('app.clientAccess.notice.removed')
  })
  removeTarget.value = null
  confirming.value = false
}

async function confirmDelete(): Promise<void> {
  const target = deleteTarget.value
  if (target === null) return
  confirming.value = true
  await run(target, async () => {
    await clientAccessApi.delete(props.agencyId, props.brandId, target.id)
    people.value = people.value.filter((p) => p.id !== target.id)
    notice.value = t('app.clientAccess.notice.deleted')
  })
  deleteTarget.value = null
  confirming.value = false
}

async function copyLink(): Promise<void> {
  if (portalUrl.value === null) return
  actionError.value = null
  try {
    await navigator.clipboard.writeText(portalUrl.value)
    notice.value = t('app.clientAccess.notice.copied')
  } catch {
    actionError.value = t('app.clientAccess.errors.actionFailed')
  }
}

onMounted(load)
defineExpose({ load })
</script>

<template>
  <section class="agency-card" data-test="client-access-panel">
    <div class="agency-panel__head">
      <div>
        <h2 class="agency-card__title">{{ t('app.clientAccess.title') }}</h2>
        <p class="agency-panel__subtitle">{{ t('app.clientAccess.subtitle') }}</p>
      </div>
      <v-btn
        v-if="canManage"
        color="primary"
        variant="flat"
        prepend-icon="mdi-plus"
        data-test="client-access-add-btn"
        @click="openAdd"
      >
        {{ t('app.clientAccess.add') }}
      </v-btn>
    </div>

    <div class="client-access__link" data-test="client-access-link">
      <p class="agency-panel__subtitle ma-0" data-test="client-access-explain">
        {{ t('app.clientAccess.linkExplain') }}
      </p>
      <v-btn
        variant="outlined"
        size="small"
        prepend-icon="mdi-content-copy"
        :disabled="portalUrl === null"
        data-test="client-access-copy-btn"
        @click="copyLink"
      >
        {{ t('app.clientAccess.copyLink') }}
      </v-btn>
    </div>

    <v-alert
      v-for="n in addressMissingItems"
      :key="n"
      type="warning"
      variant="tonal"
      density="compact"
      data-test="client-access-no-address"
    >
      {{ t('app.clientAccess.noAddress') }}
    </v-alert>

    <v-alert v-if="notice" type="success" variant="tonal" data-test="client-access-notice">
      {{ notice }}
    </v-alert>
    <v-alert v-if="actionError" type="error" variant="tonal" data-test="client-access-action-error">
      {{ actionError }}
    </v-alert>

    <v-skeleton-loader v-if="loading" type="table-row@2" data-test="client-access-loading" />
    <v-alert v-else-if="error" type="error" variant="tonal" data-test="client-access-error">
      {{ error }}
    </v-alert>
    <div v-else-if="people.length === 0" data-test="client-access-empty">
      <h3 class="text-subtitle-1">{{ t('app.clientAccess.empty.heading') }}</h3>
      <p class="agency-panel__empty">{{ t('app.clientAccess.empty.body') }}</p>
    </div>
    <ul v-else class="client-access__list" data-test="client-access-list">
      <li
        v-for="p in people"
        :key="p.id"
        class="client-access__row"
        :data-test="`client-access-row-${p.id}`"
      >
        <div class="client-access__who">
          <div class="font-weight-medium" data-test="client-access-name">
            {{ p.attributes.name }}
          </div>
          <div class="text-caption text-medium-emphasis client-access__email">
            {{ p.attributes.email }}
          </div>
          <!-- PL-6X.2: a zero-or-one list (no `v-if`), so with the flag off (no key in the payload) the row gains no node, not even a comment. -->
          <div
            v-for="by in addedBy(p)"
            :key="by.name"
            class="client-access__added"
            data-test="client-access-added-by-client"
          >
            <span class="client-access__badge" data-test="client-access-badge">{{
              t('app.clientAccess.addedByClient')
            }}</span>
            <span class="text-caption text-medium-emphasis" data-test="client-access-invited-by">{{
              by.former
                ? t('app.clientAccess.invitedByFormer')
                : t('app.clientAccess.invitedBy', { name: by.name })
            }}</span>
          </div>
        </div>
        <AgencyStatusPill
          class="client-access__pill"
          :tone="
            p.attributes.status === 'active'
              ? 'success'
              : p.attributes.status === 'invited'
                ? 'info'
                : 'neutral'
          "
          :label="t(`app.clientAccess.status.${p.attributes.status}`)"
          data-test="client-access-status"
        />
        <span
          class="text-caption text-medium-emphasis client-access__last"
          data-test="client-access-last"
        >
          {{
            p.attributes.last_sign_in_at === null
              ? t('app.clientAccess.neverSignedIn')
              : t('app.clientAccess.lastSignIn', {
                  date: formatDateTime(p.attributes.last_sign_in_at, locale, {
                    dateStyle: 'medium',
                  }),
                })
          }}
        </span>
        <div v-if="canManage" class="client-access__actions">
          <v-btn
            v-if="p.attributes.status !== 'removed'"
            class="client-access__slot-1"
            variant="text"
            size="small"
            :disabled="busyId === p.id"
            data-test="client-access-send"
            @click="sendEmail(p)"
          >
            {{ t('app.clientAccess.actions.sendEmail') }}
          </v-btn>
          <v-btn
            v-if="p.attributes.status !== 'removed'"
            class="client-access__slot-2"
            variant="text"
            size="small"
            color="warning"
            :disabled="busyId === p.id"
            data-test="client-access-remove"
            @click="removeTarget = p"
          >
            {{ t('app.clientAccess.actions.removeAccess') }}
          </v-btn>
          <v-btn
            v-if="p.attributes.status === 'removed'"
            class="client-access__slot-1"
            variant="text"
            size="small"
            :disabled="busyId === p.id"
            data-test="client-access-restore"
            @click="giveBack(p)"
          >
            {{ t('app.clientAccess.actions.giveBack') }}
          </v-btn>
          <v-btn
            v-if="canDelete && p.attributes.status === 'removed'"
            class="client-access__slot-2"
            variant="text"
            size="small"
            color="error"
            :disabled="busyId === p.id"
            data-test="client-access-delete"
            @click="deleteTarget = p"
          >
            {{ t('app.clientAccess.actions.delete') }}
          </v-btn>
        </div>
      </li>
    </ul>

    <v-dialog v-model="addOpen" max-width="440" data-test="client-access-add-dialog">
      <v-card>
        <v-card-title class="text-h6 pa-4">{{ t('app.clientAccess.form.title') }}</v-card-title>
        <v-card-text>
          <form novalidate @submit.prevent="submitAdd">
            <v-text-field
              v-model="addName"
              :label="t('app.clientAccess.form.name')"
              :error-messages="nameError"
              maxlength="160"
              autocomplete="off"
              data-test="client-access-name-input"
            />
            <v-text-field
              v-model="addEmail"
              :label="t('app.clientAccess.form.email')"
              :error-messages="emailError"
              type="email"
              autocomplete="off"
              data-test="client-access-email-input"
            />
            <v-alert
              v-if="addError"
              type="error"
              variant="tonal"
              data-test="client-access-add-error"
            >
              {{ addError }}
            </v-alert>
            <button type="submit" class="d-none" tabindex="-1" aria-hidden="true" />
          </form>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" :disabled="adding" @click="addOpen = false">
            {{ t('app.clientAccess.form.cancel') }}
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :loading="adding"
            data-test="client-access-add-save"
            @click="submitAdd"
          >
            {{ t('app.clientAccess.form.save') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog
      :model-value="removeTarget !== null"
      max-width="440"
      data-test="client-access-remove-dialog"
      @update:model-value="removeTarget = null"
    >
      <v-card v-if="removeTarget">
        <v-card-title class="text-h6 pa-4">{{ t('app.clientAccess.remove.title') }}</v-card-title>
        <v-card-text data-test="client-access-remove-message">
          {{ t('app.clientAccess.remove.body', { name: removeTarget.attributes.name }) }}
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" :disabled="confirming" @click="removeTarget = null">
            {{ t('app.clientAccess.form.cancel') }}
          </v-btn>
          <v-btn
            color="warning"
            variant="flat"
            :loading="confirming"
            data-test="client-access-remove-confirm"
            @click="confirmRemove"
          >
            {{ t('app.clientAccess.remove.confirm') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog
      :model-value="deleteTarget !== null"
      max-width="440"
      data-test="client-access-delete-dialog"
      @update:model-value="deleteTarget = null"
    >
      <v-card v-if="deleteTarget">
        <v-card-title class="text-h6 pa-4">{{ t('app.clientAccess.delete.title') }}</v-card-title>
        <v-card-text data-test="client-access-delete-message">
          {{ t('app.clientAccess.delete.body', { name: deleteTarget.attributes.name }) }}
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" :disabled="confirming" @click="deleteTarget = null">
            {{ t('app.clientAccess.form.cancel') }}
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            :loading="confirming"
            data-test="client-access-delete-confirm"
            @click="confirmDelete"
          >
            {{ t('app.clientAccess.delete.confirm') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.client-access__link {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}
.client-access__list {
  list-style: none;
  margin: 0;
  padding: 0;
}
.client-access__list {
  container-type: inline-size;
}
/* One grid for every row, so the same column sits at the same place in every row (PL-4.1 walk fix 1).
 * Wide: name and email | status | last sign-in | actions. Medium (the Brand page's side column at 1600): the first three on one line,
 * the actions under them in two fixed slots. Narrow: everything stacked, left-aligned. */
.client-access__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 120px 176px;
  grid-template-areas:
    'who pill last'
    'actions actions actions';
  align-items: center;
  column-gap: 16px;
  row-gap: 4px;
  padding: 12px 0;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.client-access__who {
  grid-area: who;
  min-width: 0;
}
.client-access__email {
  overflow-wrap: anywhere;
}
.client-access__pill {
  grid-area: pill;
  justify-self: start;
}
.client-access__last {
  grid-area: last;
}
.client-access__actions {
  grid-area: actions;
  display: grid;
  grid-template-columns: 120px 104px;
  justify-content: end;
  justify-items: end;
  column-gap: 4px;
}
.client-access__slot-1 {
  grid-column: 1;
}
.client-access__slot-2 {
  grid-column: 2;
}
@container (min-width: 760px) {
  .client-access__row {
    grid-template-columns: minmax(0, 1fr) 120px 176px 228px;
    grid-template-areas: 'who pill last actions';
  }
}
@container (max-width: 420px) {
  .client-access__row {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: 'who' 'pill' 'last' 'actions';
    row-gap: 6px;
  }
  .client-access__actions {
    justify-content: start;
    justify-items: start;
  }
}
.client-access__added {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
  margin-top: 4px;
}
.client-access__badge {
  padding: 1px 8px;
  border-radius: 999px;
  background: color-mix(in srgb, rgb(var(--v-theme-info)) 16%, transparent);
  color: rgb(var(--v-theme-info));
  font-size: 12px;
  font-weight: 600;
}
</style>
