@component('mail::message')
{{ trans('campaigns.assignment_notifications.invite_received.email.greeting', ['name' => $creatorName]) }}

{{ trans('handoff.'.$kind.'.body', ['campaign' => $campaignName]) }}

@component('mail::button', ['url' => $briefUrl])
{{ trans('handoff.cta') }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
