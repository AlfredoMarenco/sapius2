@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('registro');
    $studentName = trim(($user->nombre ?? $user['nombre'] ?? '').' '.($user->apellido ?? $user['apellido'] ?? '')) ?: 'Estudiante';
    $vars = ['{alumno}' => $studentName];
@endphp
<x-mail::message>
# {{ EmailTemplateService::replacePlaceholders($tpl['heading'] ?? '¡Bienvenido a la familia SAPIUS!', $vars) }}

Hola **{{ $studentName }}**,

{{ EmailTemplateService::formatInlineHtml($tpl['body_text'] ?? '', $vars) }}

<x-mail::button :url="config('app.url') . '/login'">
{{ EmailTemplateService::replacePlaceholders($tpl['cta_label'] ?? 'Acceder a mi cuenta', $vars) }}
</x-mail::button>

Gracias por confiar en nosotros,<br>
{{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}
</x-mail::message>
