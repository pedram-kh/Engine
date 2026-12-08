@component('mail::message')
{{ trans('membership.access_ended.greeting', ['name' => $name]) }}

{{ trans('membership.access_ended.line', ['agency' => $agencyName, 'app' => config('app.name')]) }}

{{ trans('membership.access_ended.kept') }}

{{ trans('membership.access_ended.contact') }}

— {{ config('app.name') }}
@endcomponent
