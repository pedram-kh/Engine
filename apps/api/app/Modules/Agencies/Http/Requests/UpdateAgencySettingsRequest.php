<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Http\Requests;

use App\Core\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateAgencySettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'default_currency' => ['sometimes', 'string', 'size:3'],
            // Content-language default: full 24 EU languages.
            'default_language' => ['sometimes', 'string', Rule::enum(Locale::class)],
            // Sprint 7 (D-4) — the FIRST API consumer of the agencies.settings
            // jsonb. Whether creators are emailed when blacklisted. Default OFF.
            'blacklist_notification_policy' => ['sometimes', 'boolean'],
            // PL-6.2 (Q5): the agency's starting rule for a brief's three dates. Honoured only with the hand-off flag on (404 otherwise).
            'handoff_ack_working_days' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'handoff_film_days_before' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'handoff_upload_days_before' => ['sometimes', 'integer', 'min:0', 'max:120'],
            // PL-6X.1 ruling 10: the agency's Meta partner ID (digits) and a design contact e-mail, both shown to the brand's people in the
            // onboarding questionnaire and hidden there while empty. Null clears. Honoured only with the client onboarding flag on (404 otherwise).
            'meta_partner_id' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{5,24}$/'],
            'design_contact_email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:320'],
        ];
    }
}
