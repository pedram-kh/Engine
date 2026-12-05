@component('mail::message')
{{ trans('portal.questionnaire.invite.greeting', [], $lang) }}

{{ trans('portal.questionnaire.invite.body', ['agency' => $agencyName, 'brand' => $brandName], $lang) }}

{{ trans('portal.questionnaire.invite.step', [], $lang) }}

@component('mail::button', ['url' => $portalUrl])
{{ trans('portal.questionnaire.invite.cta', [], $lang) }}
@endcomponent

{{ trans('portal.questionnaire.invite.how', [], $lang) }}

{{ trans('portal.questionnaire.invite.ignore', [], $lang) }}

— {{ config('app.name') }}
@endcomponent
