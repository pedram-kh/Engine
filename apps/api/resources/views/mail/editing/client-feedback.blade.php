@component('mail::message')
{{ trans('editing.greeting', ['name' => $recipientName]) }}

{{ trans('client_ads.feedback.body', ['brand' => $brandName, 'batch' => $batchName, 'approved' => $approved, 'changes' => $changes]) }}

@component('mail::button', ['url' => $actionUrl])
{{ trans('client_ads.feedback.cta') }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
