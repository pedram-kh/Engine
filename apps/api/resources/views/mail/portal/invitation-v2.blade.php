@component('mail::message')
# {{ trans('portal.invitation.heading', ['brand' => $brandName], $lang) }}

{{ $kind === 'colleague' ? trans('portal.invitation.body_colleague', ['agency' => $agencyName, 'brand' => $brandName], $lang) : trans('portal.invitation.body', ['agency' => $agencyName, 'brand' => $brandName], $lang) }}

@if ($firstStep)
{{ trans('portal.invitation.first_step', [], $lang) }}

@endif
@component('mail::button', ['url' => $portalUrl])
{{ trans('portal.invitation.cta', [], $lang) }}
@endcomponent

{{ trans('portal.invitation.how', [], $lang) }}

{{ trans('portal.invitation.ignore', [], $lang) }}

— {{ config('app.name') }}
@endcomponent
