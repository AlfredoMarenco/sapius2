<x-mail::message>
@if($alertType === 'returned')
# Tu paquete regresó al remitente en Mérida
@else
# ¡Atención con la entrega de tu material didáctico!
@endif

Hola **{{ $studentName }}**,

@if($alertType === 'returned')
Te informamos que el envío de tu material para **{{ $courseTitle }}** fue devuelto al remitente en Mérida tras los intentos de entrega de la paquetería.
@else
Tu envío de **{{ $courseTitle }}** presenta una actualización importante: **{{ $alertSummary ?: 'tu paquete está en ruta de entrega o tuvo un intento fallido en tu domicilio' }}**.
@endif

<x-mail::panel>
**Paquetería:** {{ $carrier }}  
@if($trackingNumber)
**Número de rastreo:** `{{ $trackingNumber }}`
@endif
</x-mail::panel>

@if($alertType !== 'returned')
Por favor mantente pendiente de tu teléfono y domicilio para recibirlo y evitar que regrese a Mérida después de 2 intentos fallidos.
@endif

<x-mail::button :url="$trackingUrl ?: $portalUrl">
{{ $alertType === 'returned' ? 'Gestionar reenvío en Sapius' : 'Ver rastreo de mi envío' }}
</x-mail::button>

Saludos,  
**Equipo Sapius**
</x-mail::message>
