@component('mail::message')
{{ trans('portal.invitation.greeting', [], $lang) }}

{{ trans('portal.file_request.body', ['brand' => $brandName], $lang) }}

@component('mail::button', ['url' => $portalUrl])
{{ trans('portal.invitation.cta', [], $lang) }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
