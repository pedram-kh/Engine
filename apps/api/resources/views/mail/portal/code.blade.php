@component('mail::message')
{{ trans('portal.code.intro', [], $lang) }}

# {{ $code }}

{{ trans('portal.code.expiry', ['minutes' => $minutes], $lang) }}

— {{ config('app.name') }}
@endcomponent
