@component('mail::message')
{{ trans('campaigns.assignment_notifications.invite_received.email.greeting', ['name' => $creatorName]) }}

{{ trans('campaigns.assignment_notifications.not_selected.email.body', ['campaign' => $campaignName]) }}

@component('mail::button', ['url' => $assignmentUrl])
{{ trans('campaigns.assignment_notifications.not_selected.email.cta') }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
