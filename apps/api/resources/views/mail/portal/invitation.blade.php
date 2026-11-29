@component('mail::message')
{{ trans('portal.invitation.greeting', [], $lang) }}

{{ trans('portal.invitation.body', ['agency' => $agencyName, 'brand' => $brandName], $lang) }}

@component('mail::button', ['url' => $portalUrl])
{{ trans('portal.invitation.cta', [], $lang) }}
@endcomponent

{{ trans('portal.invitation.how', [], $lang) }}

{{ trans('portal.invitation.ignore', [], $lang) }}

— {{ config('app.name') }}
@endcomponent
