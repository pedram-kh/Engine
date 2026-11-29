@component('mail::message')
{{ trans('portal.invitation.greeting', [], $lang) }}

{{ trans('portal.work_ready.body', ['agency' => $agencyName, 'brand' => $brandName], $lang) }}

@component('mail::button', ['url' => $portalUrl])
{{ trans('portal.invitation.cta', [], $lang) }}
@endcomponent

{{ trans('portal.invitation.ignore', [], $lang) }}

— {{ config('app.name') }}
@endcomponent
