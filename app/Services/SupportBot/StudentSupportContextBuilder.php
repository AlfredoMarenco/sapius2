<?php

namespace App\Services\SupportBot;

use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\SatInvoice;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserStrikeHistory;
use App\Models\ZoomClass;
use Illuminate\Support\Facades\Schema;

class StudentSupportContextBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $missingFields = $this->detectMissingProfileFields($user);
        $strikes = (int) ($user->strikes ?? 0);
        $isBlocked = (bool) $user->is_blocked || $strikes >= 100;

        $recentStrikes = [];
        if (Schema::hasTable('user_strike_histories')) {
            $recentStrikes = UserStrikeHistory::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->take(3)
                ->get(['action', 'details', 'created_at'])
                ->map(fn (UserStrikeHistory $item) => [
                    'action' => $item->action,
                    'details' => $item->details,
                    'date' => $item->created_at?->format('Y-m-d H:i'),
                ])
                ->all();
        }

        $courses = [];
        $scheduledCourseIds = [];
        if (Schema::hasTable('inscripciones') && Schema::hasTable('cursos_programados')) {
            $enrollments = Enrollment::query()
                ->with(['scheduledCourse.course'])
                ->where('user_id', $user->id)
                ->latest('id')
                ->take(5)
                ->get();

            foreach ($enrollments as $enrollment) {
                $scheduled = $enrollment->scheduledCourse;
                if ($scheduled) {
                    $scheduledCourseIds[] = $scheduled->id;
                }
                $courses[] = [
                    'title' => $scheduled?->course?->titulo ?? 'Curso',
                    'status' => $enrollment->aceptado ?? 'pendiente',
                    'ends_at' => $scheduled?->fecha_fin ? (string) $scheduled->fecha_fin : null,
                ];
            }
        }

        $shipments = [];
        if (Schema::hasTable('material_shipments')) {
            $shipments = MaterialShipment::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->take(3)
                ->get(['delivery_mode', 'status', 'carrier', 'tracking_number'])
                ->map(fn (MaterialShipment $shipment) => [
                    'mode' => $shipment->delivery_mode,
                    'status' => $shipment->status,
                    'carrier' => $shipment->carrier,
                    'tracking_number' => $shipment->tracking_number,
                ])
                ->all();
        }

        $invoices = [];
        if (Schema::hasTable('sat_invoices')) {
            $invoices = SatInvoice::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->take(3)
                ->get(['series', 'folio_number', 'status', 'total', 'stamped_at'])
                ->map(fn (SatInvoice $invoice) => [
                    'folio' => trim(($invoice->series ?? '').($invoice->folio_number ?? '')),
                    'status' => $invoice->status,
                    'total' => $invoice->total,
                    'date' => $invoice->stamped_at?->format('Y-m-d'),
                ])
                ->all();
        }

        $zoomClasses = [];
        if ($scheduledCourseIds !== [] && Schema::hasTable('zoom_classes')) {
            $zoomClasses = ZoomClass::query()
                ->whereIn('curso_programado_id', $scheduledCourseIds)
                ->where('is_active', true)
                ->where('scheduled_at', '>=', now()->subHours(2))
                ->orderBy('scheduled_at')
                ->take(3)
                ->get(['title', 'scheduled_at', 'duration_minutes', 'is_active', 'status'])
                ->map(fn (ZoomClass $zoom) => [
                    'title' => $zoom->title,
                    'scheduled_at' => $zoom->scheduled_at?->format('Y-m-d H:i'),
                    'status' => $zoom->computedStatus(),
                ])
                ->all();
        }

        $openTicketsCount = 0;
        if (Schema::hasTable('support_tickets')) {
            $openTicketsCount = SupportTicket::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['open', 'answered'])
                ->count();
        }

        return [
            'student_name' => $user->nombre_completo ?: $user->name ?: 'Alumno',
            'validated' => $user->validado === 'si',
            'profile_incomplete' => $missingFields !== [],
            'missing_profile_fields' => $missingFields,
            'strikes' => $strikes,
            'is_blocked' => $isBlocked,
            'recent_strikes' => $recentStrikes,
            'has_mac_bound' => ! empty($user->mac_address),
            'has_pending_mac' => ! empty($user->pending_mac_address),
            'courses' => $courses,
            'shipments' => $shipments,
            'invoices' => $invoices,
            'zoom_classes' => $zoomClasses,
            'open_tickets_count' => $openTicketsCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function toPromptText(array $context): string
    {
        $lines = [
            "Alumno: {$context['student_name']}",
            'Validación académica: '.($context['validated'] ? 'Validado' : 'Pendiente'),
            'Expediente: '.($context['profile_incomplete'] ? 'Incompleto (faltan: '.implode(', ', $context['missing_profile_fields']).')' : 'Completo'),
            "Strikes actuales: {$context['strikes']} | Cuenta bloqueada: ".($context['is_blocked'] ? 'SÍ' : 'NO'),
            'Equipo Electron vinculado: '.($context['has_mac_bound'] ? 'Sí' : 'No').' | Cambio de MAC pendiente: '.($context['has_pending_mac'] ? 'Sí' : 'No'),
            'Cursos inscritos: '.count($context['courses']).' | Envíos: '.count($context['shipments']).' | Facturas: '.count($context['invoices']).' | Tickets abiertos: '.$context['open_tickets_count'],
        ];

        if ($context['courses'] !== []) {
            $courseSummary = array_map(fn (array $c) => "{$c['title']} ({$c['status']})", $context['courses']);
            $lines[] = 'Detalle cursos: '.implode('; ', $courseSummary);
        }

        if ($context['shipments'] !== []) {
            $shipSummary = array_map(fn (array $s) => "modo={$s['mode']}, estado={$s['status']}".($s['tracking_number'] ? ", guía={$s['tracking_number']}" : ''), $context['shipments']);
            $lines[] = 'Detalle envíos: '.implode('; ', $shipSummary);
        }

        if ($context['zoom_classes'] !== []) {
            $zoomSummary = array_map(fn (array $z) => "{$z['title']} ({$z['scheduled_at']}, {$z['status']})", $context['zoom_classes']);
            $lines[] = 'Próximas clases Zoom: '.implode('; ', $zoomSummary);
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<int, string>
     */
    private function detectMissingProfileFields(User $user): array
    {
        $labels = [
            'telefono' => 'teléfono',
            'foto' => 'foto de perfil',
            'folio' => 'folio CENEVAL',
            'universidad_procedencia' => 'universidad',
            'documento_identificacion' => 'identificación (INE)',
            'pase_ingreso' => 'pase de ingreso',
            'especialidad' => 'especialidad',
        ];

        if (Schema::hasColumn('users', 'fecha_sustentacion')) {
            $labels['fecha_sustentacion'] = 'fecha de sustentación';
        }

        $missing = [];
        foreach ($labels as $column => $label) {
            $val = $user->{$column} ?? null;
            if ($val === null || trim((string) $val) === '') {
                $missing[] = $label;
            }
        }

        return $missing;
    }
}
