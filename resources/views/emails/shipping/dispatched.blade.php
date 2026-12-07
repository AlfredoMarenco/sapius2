<x-mail::message>
# ¡Tu material didáctico ya tiene guía de envío!

Hola **{{ $studentName }}**,

Te informamos que el material didáctico correspondiente a **{{ $courseTitle }}** ya cuenta con su guía generada y está listo para su despacho.

<x-mail::panel>
**Paquetería:** {{ $carrier }}@if($serviceLevel) ({{ $serviceLevel }})@endif  
**Número de rastreo:** `{{ $trackingNumber }}`
</x-mail::panel>

@if($trackingUrl)
<x-mail::button :url="$trackingUrl">
Rastrear mi envío
</x-mail::button>
@endif

También puedes consultar el estado de tu envío en cualquier momento desde tu panel de alumno en Sapius.

Saludos,  
**Equipo Sapius**
</x-mail::message>
