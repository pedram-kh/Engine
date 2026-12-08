@component('mail::message')
{{ trans('editing.greeting', ['name' => $editorName]) }}

{{ trans('editing.job_assigned.body') }}

@component('mail::button', ['url' => $jobUrl])
{{ trans('editing.cta') }}
@endcomponent

— {{ config('app.name') }}
@endcomponent
