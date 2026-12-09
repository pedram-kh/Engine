@component('mail::message')
{{ trans('editing.greeting', ['name' => $editorName]) }}

{{ trans('editing.changes_requested.body') }}

@component('mail::button', ['url' => $jobUrl])
{{ trans('editing.changes_requested.cta') }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
