<x-mail::message>
# Recordatorio: Fecha límite próxima para tu material didáctico

Hola **{{ $studentName }}**,

La fecha límite para programar el envío de tu material de **{{ $courseTitle }}** está por vencer@if($deadline) (**{{ $deadline }}**)@endif.

Para poder despachar tu paquete en tiempo y forma, aún tienes pendiente:
@foreach($pendingItems as $item)
- {{ $item }}
@endforeach

<x-mail::button :url="$portalUrl">
Completar en Mis Envíos
</x-mail::button>

Saludos,  
**Equipo Sapius**
</x-mail::message>
