<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 20px 24px 30px 24px; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 8.8pt; color: #1E293B; }
  .header { background: #002146; color: #FFFFFF; padding: 12px 16px; border-radius: 6px; margin-bottom: 12px; }
  .header table { width: 100%; border-collapse: collapse; }
  .header img { height: 28px; }
  .header-title { text-align: right; }
  .header-title h1 { margin: 0; font-size: 12pt; color: #FFFFFF; }
  .header-title p { margin: 2px 0 0 0; font-size: 8pt; color: #CBD5E1; }
  .meta { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 5px; padding: 8px 12px; margin-bottom: 12px; font-size: 8.3pt; }
  .list-table { width: 100%; border-collapse: collapse; }
  .list-table th { background: #002146; color: #FFFFFF; padding: 6px 8px; text-align: left; font-size: 8pt; }
  .list-table td { border: 1px solid #CBD5E1; padding: 7px 8px; font-size: 8pt; vertical-align: middle; }
  .list-table tr:nth-child(even) td { background: #F8FAFC; }
  .sign-col { width: 165px; height: 28px; }
</style>
</head>
<body>
  <div class="header">
    <table>
      <tr>
        <td>@if($logoBase64)<img src="{{ $logoBase64 }}" alt="Sapius">@else<strong>SAPIUS</strong>@endif</td>
        <td class="header-title">
          <h1>Lista de Entrega Personal de Material</h1>
          <p>{{ $universityName }} &bull; Generado {{ now()->format('d/m/Y H:i') }}</p>
        </td>
      </tr>
    </table>
  </div>

  <div class="meta">
    <strong>Universidad:</strong> {{ $universityName }}
    @if(!empty($deliveryPoint)) &nbsp;|&nbsp; <strong>Punto:</strong> {{ $deliveryPoint }} @endif
    @if(!empty($timeWindow)) &nbsp;|&nbsp; <strong>Horario:</strong> {{ $timeWindow }} @endif
    &nbsp;|&nbsp; <strong>Total alumnos:</strong> {{ count($rows) }}
  </div>

  <table class="list-table">
    <thead>
      <tr>
        <th style="width:26px;">#</th>
        <th>Alumno</th>
        <th style="width:90px;">Teléfono</th>
        <th style="width:120px;">Paquete / Kit</th>
        <th style="width:85px;">Pago / Docs</th>
        <th class="sign-col">Firma de Recibido</th>
      </tr>
    </thead>
    <tbody>
      @forelse($rows as $idx => $row)
        <tr>
          <td>{{ $idx + 1 }}</td>
          <td>
            <strong>{{ $row['student_name'] }}</strong><br>
            <span style="color:#64748B; font-size:7pt;">{{ $row['course_title'] }}</span>
          </td>
          <td>{{ $row['student_phone'] ?: '—' }}</td>
          <td>{{ $row['package_preset_name'] ?: 'Kit Estándar' }}</td>
          <td>
            {{ $row['payment_settled'] ? 'Liquidado' : 'Pendiente' }}<br>
            <span style="color:#64748B; font-size:7pt;">{{ $row['docs_validated'] ? 'Docs OK' : 'Docs Pend.' }}</span>
          </td>
          <td class="sign-col"></td>
        </tr>
      @empty
        <tr>
          <td colspan="6" style="text-align:center; padding:18px; color:#64748B;">No hay alumnos programados para esta universidad.</td>
        </tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
