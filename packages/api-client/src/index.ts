/**
 * Public surface of `@catalyst/api-client`.
 *
 * Consumers import:
 *   - `createHttpClient` — the only place axios lives in the monorepo.
 *     Configures Sanctum SPA cookie auth, CSRF preflight, and error
 *     normalization (`docs/04-API-DESIGN.md § 4`).
 *   - `createAuthApi` — typed wrapper functions for every auth endpoint
 *     shipped through Sprint-1 chunks 3 → 5.
 *   - `ApiError` — single error class thrown by every typed function.
 *     Preserves backend error codes verbatim per chunk-4 / chunk-5
 *     standard 5.4 (`docs/PROJECT-WORKFLOW.md § 5`).
 *   - All wire DTO types under `./types`.
 */

export { createAuthApi, type AuthApi, type AuthVariant, type CreateAuthApiOptions } from './auth'
export {
  ApiError,
  copyExceedsCapMeta,
  countryInTwoMarketsMeta,
  deletionPendingMeta,
  extractFieldErrors,
  marketHasNotesMeta,
  marketHasScriptsMeta,
  marketHasPersonasMeta,
  personaInUseByConceptsMeta,
  uspInUseMeta,
  type ApiErrorDetail,
  type ApiErrorOptions,
} from './errors'
export {
  createHttpClient,
  type CreateHttpClientOptions,
  type HttpAuthMode,
  type HttpClient,
  type HttpRequestOptions,
} from './http'
export { formatCurrency, formatDate, formatDateTime, formatFileSize } from './format'
export { downloadPresignedBlob, uploadToPresignedUrl } from './presigned'
export {
  blobSource,
  createFootageUploader,
  FootagePutError,
  FootageUploadError,
  putPartWithFetch,
  type FootageProgressEvent,
  type FootageSource,
  type FootageUploadApi,
  type FootageUploader,
  type FootageUploaderOptions,
  type FootageUploadFailure,
  type FootageUploadRun,
} from './footageUpload'
export {
  EU_LANGUAGES,
  WORLD_LANGUAGES,
  UI_LOCALES,
  LANGUAGE_ENDONYMS,
  WORLD_LANGUAGE_ENDONYMS,
  euLanguageOptions,
  worldLanguageOptions,
  languageEndonym,
  type EuLanguage,
  type WorldLanguage,
  type UiLocale,
  type LanguageOption,
} from './locales'
export {
  COUNTRY_OPTIONS,
  LAUNCH_MARKET_COUNTRY_CODES,
  labelForCountryCode,
  type CountryOption,
} from './countries'
export {
  CATEGORY_ORDER,
  PLURAL_CATEGORIES,
  buildPluralRules,
  pluralFormCount,
  type PluralCategory,
  type PluralRule,
} from './plural-rules'
export { quoted } from './quoted'
export { WIZARD_HIDDEN_STEPS, isWizardStepHidden } from './wizard'
export * from './types'
