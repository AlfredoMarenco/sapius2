@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('lecciones_atrasadas');
    $studentName = $student->nombre ?? $student['nombre'] ?? 'Estudiante';
    $vars = ['{alumno}' => (string) $studentName];
@endphp
<x-mail::message>
# Hola {{ $studentName }},

{{ EmailTemplateService::formatInlineHtml($tpl['intro_text'] ?? '', $vars) }}

### Lecciones pendientes de completar:

@foreach ($overdueLessons as $lesson)
<x-mail::panel>
**Módulo:** {{ $lesson['modulo'] }}<br>
**Lección:** {{ $lesson['titulo'] }}

**Fecha Límite:** {{ $lesson['fecha_final'] }}
@if($lesson['is_expired'] ?? false)
<span style="color: #C53030;"><strong>(CERRADA)</strong></span>
@else
<span style="color: #B7791F;"><strong>(ATRASADA)</strong></span>
@endif
</x-mail::panel>
@endforeach

{{ EmailTemplateService::formatInlineHtml($tpl['closing_text'] ?? '', $vars) }}

<x-mail::button :url="config('app.url') . '/alumno'">
{{ EmailTemplateService::replacePlaceholders($tpl['cta_label'] ?? 'Ir a mis cursos', $vars) }}
</x-mail::button>

Si tienes alguna duda o necesitas apoyo técnico, no dudes en contactarnos.

Atentamente,<br>
<strong>El equipo de {{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}</strong>
</x-mail::message>
