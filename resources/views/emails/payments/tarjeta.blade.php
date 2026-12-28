@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('pago_tarjeta');
    $vars = [
        '{alumno}' => (string) ($datos['name_alumno'] ?? 'Estudiante'),
        '{curso}' => (string) ($datos['identificador'] ?? ''),
    ];
@endphp
<x-mail::message>
# ¡Hola {{ $datos['name_alumno'] }}!

{{ EmailTemplateService::formatInlineHtml($tpl['intro_text'] ?? '', $vars) }}

<x-mail::panel>
**Curso:** {{ $datos['identificador'] }}<br>
**Monto:** ${{ number_format($datos['precio'], 2) }} MXN<br>
@if(($datos['installments'] ?? 1) > 1 && !empty($datos['monthly_amount']))
**Plan de Pago:** {{ $datos['installments'] }} Meses Sin Intereses (${{ number_format($datos['monthly_amount'], 2) }} MXN / mes)<br>
@elseif(($datos['tipo_pago'] ?? '') === 'tarjeta')
**Plan de Pago:** Una sola exhibición<br>
@endif
**Id Transacción:** {{ $datos['id_carge'] }}
</x-mail::panel>

Si tienes alguna duda, responde a este correo y te ayudaremos.

> **Nota:** {{ EmailTemplateService::replacePlaceholders($tpl['note_text'] ?? '', $vars) }}

Gracias,<br>
{{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}
</x-mail::message>
