@component('mail::message')
{{ trans('editing.greeting', ['name' => $editorName]) }}

{{ trans('editing.changes_requested.body') }}
@if (! empty($withClient))

{{ trans('client_ads.editor_line') }}
@endif

@component('mail::button', ['url' => $jobUrl])
{{ trans('editing.changes_requested.cta') }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
