@component('mail::message')
{{ trans('portal.invitation.greeting', [], $lang) }}

{{ trans('portal.questionnaire.invite.body', ['agency' => $agencyName, 'brand' => $brandName], $lang) }}

{{ trans('portal.questionnaire.invite.step', [], $lang) }}

@component('mail::button', ['url' => $portalUrl])
{{ trans('portal.invitation.cta', [], $lang) }}
@endcomponent

{{ trans('portal.invitation.how', [], $lang) }}

{{ trans('portal.invitation.ignore', [], $lang) }}

— {{ config('app.name') }}
@endcomponent
