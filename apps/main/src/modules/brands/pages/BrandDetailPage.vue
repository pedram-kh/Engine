<script setup lang="ts">
import { formatDateTime } from '@catalyst/api-client'
import type { BrandResource } from '@catalyst/api-client'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { brandsApi } from '../api/brands.api'
import BrandClientAccessPanel from '../components/BrandClientAccessPanel.vue'
import BrandClientFilesPanel from '../components/BrandClientFilesPanel.vue'
import BrandQuestionnairePanel from '../components/BrandQuestionnairePanel.vue'
import BrandWavesPanel from '../components/BrandWavesPanel.vue'
import BrandEditingKit from '@/modules/editing/components/BrandEditingKit.vue'
import BrandAdLibrary from '@/modules/editing/components/BrandAdLibrary.vue'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()

// PL-1.1: with `waves_enabled` off none of the two-column layout or the panels is drawn, and the DOM is
// the page it was before.
const wavesOn = computed(() => authStore.user?.attributes.features?.waves === true)
// A one-item `v-for`, not a `v-if`, on purpose: a false `v-if` leaves a comment node in the DOM, and with
// `waves_enabled` off the page must be identical to the one before PL-1.1 (the agency walk's DOM hash saw it).
// An empty `v-for` leaves nothing.
const sideColumns = computed(() => (wavesOn.value && agencyStore.currentAgencyId ? ['side'] : []))
/** A9: set by the questionnaire card; the Client files button to the answers shows only once it is true. */
const questionnaireSent = ref(false)

const canWriteWaves = computed(
  () =>
    (agencyStore.currentRole === 'agency_admin' || agencyStore.currentRole === 'agency_manager') &&
    brand.value?.attributes.status === 'active',
)

// PL-4.1: the Client access panel, only while `features.portal` is on. A one-item `v-for` again (see above): with the flag off
// nothing is added to the page, not even a comment node.
// The API only sends `portal: true` when all four flags are on; the page asks for all four anyway, so a payload that ever said
// otherwise cannot draw the card (pinned by the four-flag matrix in BrandDetailPage.portal.spec.ts).
const portalPanels = computed(() => {
  const features = authStore.user?.attributes.features
  return features?.portal === true &&
    features.waves === true &&
    features.strategy === true &&
    features.creators_scripts === true
    ? ['portal']
    : []
})
// PL-6X.1: the onboarding questionnaire card, only while `features.client_onboarding` is on (the API sends it only with the portal flags on
// too). Again a zero-or-one list: with the flag off nothing is added, not even a comment node.
const questionnairePanels = computed(() =>
  portalPanels.value.length > 0 && authStore.user?.attributes.features?.client_onboarding === true
    ? ['questionnaire']
    : [],
)
// PL-7.1: the Editing kit card, only while `features.editing` is on. A zero-or-one list: with the flag off nothing is added (not even a
// comment node) and no `editing/*` request is made.
const editingKitPanels = computed(() =>
  authStore.user?.attributes.features?.editing === true ? ['editing-kit'] : [],
)
const canDeletePeople = computed(() => agencyStore.currentRole === 'agency_admin')
// PL-8 Session B (2d): the "Brand" and "Ad library" tabs, only while `features.client_ad_review` is on. Zero-or-one lists again: with the
// flag off there is no tab bar, the brand's details are drawn exactly as before, and no `ad-library` request is made.
const libraryOn = computed(() => authStore.user?.attributes.features?.client_ad_review === true)
const libraryTabs = computed(() => (libraryOn.value ? ['tabs'] : []))
const tab = ref<'brand' | 'library'>(
  libraryOn.value && route.query.tab === 'library' ? 'library' : 'brand',
)
const libraryPanels = computed(() =>
  libraryOn.value && tab.value === 'library' && brand.value !== null && agencyStore.currentAgencyId
    ? ['library']
    : [],
)
const canDownloadAds = computed(
  () => agencyStore.currentRole === 'agency_admin' || agencyStore.currentRole === 'agency_manager',
)

const brand = ref<BrandResource | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const archiveDialog = ref(false)
const archiving = ref(false)
const archiveError = ref<string | null>(null)

const ulid = route.params.ulid as string

/** Set by BrandCreatePage when the post-create logo upload failed (D7). */
const logoUploadFailed = route.query.logo_failed === '1'

async function loadBrand(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return

  loading.value = true
  error.value = null
  try {
    const res = await brandsApi.show(agencyId, ulid)
    brand.value = res.data
  } catch {
    error.value = t('app.brands.errors.loadFailed')
  } finally {
    loading.value = false
  }
}

async function confirmArchive(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || brand.value === null) return

  archiving.value = true
  archiveError.value = null
  try {
    await brandsApi.archive(agencyId, ulid)
    archiveDialog.value = false
    await router.push({ name: 'brands.list' })
  } catch {
    archiveError.value = t('app.brands.errors.archiveFailed')
  } finally {
    archiving.value = false
  }
}

onMounted(loadBrand)
</script>

<template>
  <div class="agency-page agency-page--snug" data-test="brand-detail-page">
    <AgencyPageHeader
      :title="brand?.attributes.name ?? t('app.brands.detail.title')"
      title-test="brand-detail-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{ name: 'brands.list' }"
          class="agency-icon-square"
          :aria-label="t('app.brands.actions.backToList')"
        />
      </template>
      <template v-if="brand" #title-suffix>
        <AgencyStatusPill
          kind="brand"
          :status="brand.attributes.status"
          data-test="brand-detail-status"
        />
      </template>
      <!-- An archived brand is readable (a campaign or pool can still point at one, AH-116 A3) but
           not editable: its `update` route does not resolve archived brands, so Edit would 404,
           and Archive is already done. The Archived pill beside the title says why. -->
      <template v-if="brand && brand.attributes.status === 'active'" #actions>
        <div class="d-flex ga-2">
          <v-btn
            variant="outlined"
            :to="{ name: 'brands.edit', params: { ulid } }"
            data-test="brand-edit-btn"
          >
            {{ t('app.brands.actions.edit') }}
          </v-btn>
          <v-btn
            color="warning"
            variant="outlined"
            data-test="brand-archive-btn"
            @click="archiveDialog = true"
          >
            {{ t('app.brands.actions.archive') }}
          </v-btn>
        </div>
      </template>
    </AgencyPageHeader>

    <v-tabs
      v-for="b in libraryTabs"
      :key="b"
      v-model="tab"
      density="compact"
      class="mb-4"
      data-test="brand-detail-tabs"
    >
      <v-tab value="brand" class="text-none" data-test="brand-detail-tab-brand">{{
        t('app.editing.client.library.tabBrand')
      }}</v-tab>
      <v-tab value="library" class="text-none" data-test="brand-detail-tab-library">{{
        t('app.editing.client.library.tab')
      }}</v-tab>
    </v-tabs>

    <!-- Loading skeleton -->
    <v-skeleton-loader v-if="loading" type="article" data-test="brand-detail-skeleton" />

    <!-- Error -->
    <v-alert v-else-if="error" type="error" variant="tonal" data-test="brand-detail-error">
      {{ error }}
    </v-alert>

    <!-- Brand details -->
    <div
      v-else-if="brand && tab === 'brand'"
      class="agency-detail"
      :class="{ 'agency-detail--with-side': wavesOn }"
    >
      <div class="agency-detail__main">
        <!--
          The create flow uploads the logo AFTER the brand row exists (D7), so a
          failed upload lands here. Say it plainly: the brand was created, the
          logo was not, and the next edit will require one.
        -->
        <v-alert
          v-if="logoUploadFailed"
          type="warning"
          variant="tonal"
          data-test="brand-detail-logo-failed"
        >
          {{ t('app.brands.logo.errors.uploadFailedAfterCreate') }}
        </v-alert>

        <section class="agency-card" data-test="brand-detail-card">
          <div class="d-flex align-center ga-4">
            <v-avatar size="72" rounded="lg" color="surface-variant" data-test="brand-detail-logo">
              <v-img
                v-if="brand.attributes.logo_url"
                :src="brand.attributes.logo_url"
                :alt="t('app.brands.logo.alt')"
                cover
              />
              <v-icon v-else icon="mdi-image-outline" />
            </v-avatar>
            <h2 class="agency-card__title">{{ brand.attributes.name }}</h2>
          </div>

          <hr class="agency-card__rule" />

          <dl class="agency-fields">
            <div v-if="brand.attributes.slug" class="agency-field" data-test="brand-detail-slug">
              <dt class="agency-field__label">{{ t('app.brands.fields.slug') }}</dt>
              <dd class="agency-field__value">{{ brand.attributes.slug }}</dd>
            </div>
            <div
              v-if="brand.attributes.industry"
              class="agency-field"
              data-test="brand-detail-industry"
            >
              <dt class="agency-field__label">{{ t('app.brands.fields.industry') }}</dt>
              <dd class="agency-field__value">{{ brand.attributes.industry }}</dd>
            </div>
            <div
              v-if="brand.attributes.website_url"
              class="agency-field"
              data-test="brand-detail-website"
            >
              <dt class="agency-field__label">{{ t('app.brands.fields.websiteUrl') }}</dt>
              <dd class="agency-field__value">{{ brand.attributes.website_url }}</dd>
            </div>
            <div class="agency-field" data-test="brand-detail-created-at">
              <dt class="agency-field__label">{{ t('app.brands.fields.createdAt') }}</dt>
              <dd class="agency-field__value">
                {{ formatDateTime(brand.attributes.created_at, locale, { dateStyle: 'medium' }) }}
              </dd>
            </div>
          </dl>

          <template v-if="brand.attributes.description">
            <hr class="agency-card__rule" />
            <div class="agency-field" data-test="brand-detail-description">
              <h3 class="agency-field__label">{{ t('app.brands.fields.description') }}</h3>
              <p class="agency-field__text ma-0">{{ brand.attributes.description }}</p>
            </div>
          </template>
        </section>
      </div>

      <div
        v-for="side in sideColumns"
        :key="side"
        class="agency-detail__side"
        data-test="brand-detail-side"
      >
        <BrandClientFilesPanel
          :agency-id="agencyStore.currentAgencyId ?? ''"
          :brand-id="ulid"
          :can-write="canWriteWaves"
          :questionnaire-sent="questionnaireSent"
        />
        <BrandWavesPanel
          :agency-id="agencyStore.currentAgencyId ?? ''"
          :brand-id="ulid"
          :brand-name="brand.attributes.name"
          :can-write="canWriteWaves"
        />
        <BrandQuestionnairePanel
          v-for="p in questionnairePanels"
          :key="p"
          :agency-id="agencyStore.currentAgencyId ?? ''"
          :brand-id="ulid"
          :can-manage="canWriteWaves"
          @state="(s) => (questionnaireSent = s !== 'unsent')"
        />
        <BrandClientAccessPanel
          v-for="p in portalPanels"
          :key="p"
          :agency-id="agencyStore.currentAgencyId ?? ''"
          :brand-id="ulid"
          :can-manage="canWriteWaves"
          :can-delete="canDeletePeople"
        />
        <BrandEditingKit
          v-for="p in editingKitPanels"
          :key="p"
          :agency-id="agencyStore.currentAgencyId ?? ''"
          :brand-id="ulid"
          :can-manage="canWriteWaves"
        />
      </div>
    </div>

    <BrandAdLibrary
      v-for="p in libraryPanels"
      :key="p"
      :agency-id="agencyStore.currentAgencyId ?? ''"
      :brand-id="ulid"
      :can-download="canDownloadAds"
    />

    <!-- Archive dialog -->
    <v-dialog v-model="archiveDialog" max-width="440" data-test="brand-detail-archive-dialog">
      <v-card v-if="brand">
        <v-card-title class="text-h6 pa-4">
          {{ t('app.brands.archive.confirmTitle') }}
        </v-card-title>
        <v-card-text>
          <p data-test="brand-detail-archive-message">
            {{ t('app.brands.archive.confirmMessage', { name: brand.attributes.name }) }}
          </p>
          <v-alert
            v-if="archiveError"
            type="error"
            variant="tonal"
            class="mt-2"
            data-test="brand-detail-archive-error"
          >
            {{ archiveError }}
          </v-alert>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn
            variant="text"
            :disabled="archiving"
            data-test="brand-detail-archive-cancel"
            @click="archiveDialog = false"
          >
            {{ t('app.brands.archive.cancel') }}
          </v-btn>
          <v-btn
            color="warning"
            variant="flat"
            :loading="archiving"
            data-test="brand-detail-archive-confirm"
            @click="confirmArchive"
          >
            {{ t('app.brands.archive.confirm') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>
