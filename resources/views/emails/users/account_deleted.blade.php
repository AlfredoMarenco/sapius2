<x-mail::message>
# Confirmación de eliminación de cuenta

Hola, {{ $snapshot['nombre'] ?: 'usuario' }}:

@if (! empty($snapshot['request_date']))
Recibimos tu solicitud del {{ $snapshot['request_date'] }} para eliminar tu cuenta y cancelar tus datos personales.
@else
Te confirmamos que atendimos tu solicitud para eliminar tu cuenta y cancelar tus datos personales.
@endif

Te confirmamos que ya eliminamos tu cuenta de {{ $snapshot['role_label'] }} (usuario **{{ $snapshot['username'] }}**) de la plataforma Sapius, junto con los datos asociados a ella: {{ $snapshot['deleted_data_summary'] }}. No conservamos ningún otro dato personal tuyo.

Si en el futuro quieres volver a registrarte, con gusto te atenderemos.

Saludos cordiales,<br>
**Atención Sapius**
</x-mail::message>
