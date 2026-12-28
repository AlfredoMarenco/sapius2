@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('examen_finalizado');
@endphp
<x-mail::message>
# {{ $tpl['heading'] ?? 'Resultados de Examen' }}

{{ EmailTemplateService::formatInlineHtml($tpl['intro_text'] ?? 'Has finalizado la prueba con el siguiente puntaje:') }}

<x-mail::table>
| Total preguntas | Respuestas correctas | Puntaje final |
|:---------------:|:--------------------:|:-------------:|
| {{ $examen->total_preguntas ?? $examen['total_preguntas'] ?? 0 }} | {{ $examen->total_correctas ?? $examen['total_correctas'] ?? 0 }} | **{{ $examen->score_total ?? $examen['score_total'] ?? 0 }}** |
</x-mail::table>

<x-mail::button :url="config('app.url') . '/alumno'">
{{ $tpl['cta_label'] ?? 'Ver detalles en mi panel' }}
</x-mail::button>

Gracias,<br>
{{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}
</x-mail::message>
