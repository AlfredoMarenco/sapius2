@php
    use App\Services\EmailTemplateService;

    $resolvedScheduled = $scheduledCourse ?? null;
    if (! $resolvedScheduled && isset($inscripcion)) {
        try {
            $resolvedScheduled = method_exists($inscripcion, 'scheduledCourse')
                ? $inscripcion->scheduledCourse
                : (method_exists($inscripcion, 'CursoProgramado') ? $inscripcion->CursoProgramado : null);
        } catch (\Throwable) {
            $resolvedScheduled = null;
        }
    }

    $resolvedCourse = $courseModel ?? null;
    if (! $resolvedCourse && $resolvedScheduled) {
        try {
            $resolvedCourse = method_exists($resolvedScheduled, 'course')
                ? $resolvedScheduled->course
                : (method_exists($resolvedScheduled, 'Curso') ? $resolvedScheduled->Curso : null);
        } catch (\Throwable) {
            $resolvedCourse = null;
        }
    }

    $resolvedUser = $studentUser ?? null;
    if (! $resolvedUser && isset($inscripcion)) {
        try {
            $resolvedUser = method_exists($inscripcion, 'user')
                ? $inscripcion->user
                : (method_exists($inscripcion, 'User') ? $inscripcion->User : null);
        } catch (\Throwable) {
            $resolvedUser = null;
        }
    }

    $resolvedTitle = $courseTitle
        ?? $resolvedCourse?->title
        ?? $resolvedCourse?->titulo
        ?? $resolvedScheduled?->identificador
        ?? $resolvedScheduled?->internal_id
        ?? 'SAPIUS';

    $headingTitle = EmailTemplateService::normalizeProductHeading((string) $resolvedTitle, 'Curso');

    $studentName = $resolvedUser?->nombre_completo
        ?: ($resolvedUser?->nombre ?? $resolvedUser?->name ?? 'Estudiante');

    $studentUsername = $resolvedUser?->username ?? '';

    $categoryName = strtolower((string) ($resolvedScheduled?->category?->name ?? ''));
    $isGuide = str_contains($categoryName, 'guia') || str_contains($categoryName, 'guía');
    $isSim = str_contains($categoryName, 'simulador');
    $templateKey = $isGuide ? 'auto_aceptacion_guia' : ($isSim ? 'auto_aceptacion_simulador' : 'auto_aceptacion_curso');

    $tpl = app(EmailTemplateService::class)->getTemplate($templateKey);
    $vars = [
        '{curso}' => (string) $resolvedTitle,
        '{alumno}' => (string) $studentName,
        '{usuario}' => (string) $studentUsername,
        '{whatsapp_soporte}' => '999 364 8594',
    ];

    $rulesLines = array_values(array_filter(array_map('trim', explode("\n", (string) ($tpl['rules_text'] ?? '')))));

    $fechaInicio = $resolvedScheduled?->fecha_inicio ?? $resolvedScheduled?->start_date ?? null;
    $fechaFin = $resolvedScheduled?->fecha_fin ?? $resolvedScheduled?->end_date ?? null;
@endphp
<x-mail::message>
# {{ $headingTitle }}
<div style="text-align: center; color: #E8553E; font-size: 16px; margin-bottom: 20px;">
<strong>{{ EmailTemplateService::replacePlaceholders($tpl['banner_quote'] ?? '', $vars) }}</strong>
</div>

¡Buenos días, <strong>{{ $studentName }}</strong>!

{{ EmailTemplateService::formatInlineHtml($tpl['intro_text'] ?? '', $vars) }}

<strong>Usuario:</strong> {{ $studentUsername }}

{{ EmailTemplateService::formatInlineHtml($tpl['body_text'] ?? '', $vars) }}

@if($fechaInicio && $fechaFin)
<x-mail::panel>
<strong>Nota:</strong> El acceso se abre el <strong>{{ \Carbon\Carbon::parse($fechaInicio)->translatedFormat('d \d\e F') }}</strong> y se cierra el <strong>{{ \Carbon\Carbon::parse($fechaFin)->translatedFormat('d \d\e F') }} a las 11:59 pm.</strong>
</x-mail::panel>
@endif

@if(config('invoicing.enabled'))
### 📌 Factura
Si requieres factura, solicita tu comprobante dentro del mismo mes en la sección de Facturación de tu panel.

---
@endif

@if(count($rulesLines) > 0)
### 🔒 Normas importantes de la plataforma:
@foreach($rulesLines as $ruleLine)
- {{ $ruleLine }}
@endforeach
@endif

<br>

<strong>Contacto:</strong><br>
Correo: [sapius.com.mx@gmail.com](mailto:sapius.com.mx@gmail.com)<br>
Móvil: 9992-98-87-44

<x-mail::button :url="config('app.url') . '/login'">
{{ EmailTemplateService::replacePlaceholders($tpl['cta_label'] ?? 'Acceder a SAPIUS', $vars) }}
</x-mail::button>

{{ EmailTemplateService::formatInlineHtml($tpl['closing_text'] ?? '', $vars) }}
</x-mail::message>
