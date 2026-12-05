@component('mail::message')
{{ trans('portal.questionnaire.activity.greeting', ['name' => $recipientName]) }}

{{ trans("portal.questionnaire.activity.{$key}.body", ['brand' => $brandName]) }}

@component('mail::button', ['url' => $actionUrl])
{{ trans('portal.questionnaire.activity.cta') }}
@endcomponent

{{ trans('portal.questionnaire.activity.footer') }}

— {{ $appName }}
@endcomponent
