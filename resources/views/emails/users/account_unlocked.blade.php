@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('cuenta_reactivada');
    $studentName = $user->nombre ?? $user['nombre'] ?? 'Alumno';
    $vars = ['{alumno}' => (string) $studentName];
@endphp
<x-mail::message>
# {{ EmailTemplateService::replacePlaceholders($tpl['heading'] ?? '¡Tu cuenta ha sido reactivada!', $vars) }}

Hola **{{ $studentName }}**,

{{ EmailTemplateService::formatInlineHtml($tpl['body_text'] ?? '', $vars) }}

<x-mail::button :url="config('app.url') . '/login'">
{{ EmailTemplateService::replacePlaceholders($tpl['cta_label'] ?? 'Acceder a mi cuenta', $vars) }}
</x-mail::button>

Si tienes alguna duda, por favor contacta a soporte técnico respondiendo a este correo.

Gracias,<br>
{{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}
</x-mail::message>
