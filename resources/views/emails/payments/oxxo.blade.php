@php
    use App\Services\EmailTemplateService;

    $tpl = app(EmailTemplateService::class)->getTemplate('pago_oxxo');
    $vars = ['{alumno}' => ''];
@endphp
<x-mail::message>
# {{ EmailTemplateService::replacePlaceholders($tpl['heading'] ?? 'Bienvenido(a) al curso', $vars) }}

**¡Gracias por iniciar tu inscripción!**

{{ EmailTemplateService::formatInlineHtml($tpl['intro_text'] ?? '', $vars) }}

<x-mail::panel>
### Ficha de Pago OXXOPay

**Monto a pagar:**<br>
<span style="font-size: 24px; font-weight: bold; color: #2d3748;">$ {{ number_format(isset($datos['monto']) ? $datos['monto']/100 : 0, 2) }} MXN</span><br>
<small>OXXO cobrará una comisión adicional al momento de realizar el pago.</small>

<br>

**Referencia:**<br>
<span style="font-size: 28px; font-weight: bold; color: #e53e3e; letter-spacing: 2px;">{{ isset($datos['referencia']) ? join("-", str_split($datos['referencia'], 4)) : '' }}</span>
</x-mail::panel>

### Instrucciones

1. Acude a la tienda OXXO más cercana. [Encuéntrala aquí](https://www.google.com.mx/maps/search/oxxo/).
2. Indica en caja que quieres realizar un pago de **OXXOPay**.
3. Dicta al cajero el número de referencia en esta ficha para que tecleé directamente en la pantalla de venta.
4. Realiza el pago correspondiente con dinero en efectivo.
5. Al confirmar tu pago, el cajero te entregará un comprobante impreso. **En él podrás verificar que se haya realizado correctamente.** Conserva este comprobante de pago.

{{ EmailTemplateService::formatInlineHtml($tpl['closing_text'] ?? '', $vars) }}

Gracias,<br>
{{ str_starts_with(strtolower((string) config('app.name')), 'sapius') ? 'Sapius' : config('app.name') }}
</x-mail::message>
