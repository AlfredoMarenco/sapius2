@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('cuenta_bloqueada');
    $studentName = $user->nombre ?? $user['nombre'] ?? 'Alumno';
    $vars = ['{alumno}' => (string) $studentName];
@endphp
<x-mail::message>
# {{ EmailTemplateService::replacePlaceholders($tpl['heading'] ?? 'Aviso de Seguridad: Cuenta Bloqueada', $vars) }}

Hola **{{ $studentName }}**,

El sistema de monitoreo antiplagio de **Sapius** ha bloqueado temporalmente tu cuenta tras alcanzar **{{ $strikes }} / 100 puntos** de advertencia.

**Último motivo registrado:** {{ $reason }}

{{ EmailTemplateService::formatInlineHtml($tpl['body_text'] ?? '', $vars) }}

<x-mail::button :url="'https://wa.me/' . config('elearning.unlock_whatsapp', '529993648594')">
{{ EmailTemplateService::replacePlaceholders($tpl['cta_label'] ?? 'Contactar a Soporte por WhatsApp', $vars) }}
</x-mail::button>

Gracias,<br>
{{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}
</x-mail::message>
