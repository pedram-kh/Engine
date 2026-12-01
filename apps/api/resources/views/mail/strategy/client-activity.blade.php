@component('mail::message')
{{ trans('client_activity.greeting', ['name' => $recipientName]) }}

{{ trans('client_activity.body', ['brand' => $brandName, 'wave' => $waveName]) }}

@component('mail::button', ['url' => $actionUrl])
{{ trans('client_activity.cta') }}
@endcomponent

{{ trans('client_activity.footer') }}

— {{ $appName }}
@endcomponent
