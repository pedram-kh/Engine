@component('mail::message')
{{ trans('portal.invitation.greeting', [], $lang) }}

{{ trans($again ? 'client_ads.ads_updated.body' : 'client_ads.ads_ready.body', ['agency' => $agencyName, 'batch' => $batchName], $lang) }}

{{ trans('client_ads.count', ['count' => $count], $lang) }}

@component('mail::button', ['url' => $portalUrl])
{{ trans('client_ads.ads_ready.cta', [], $lang) }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
