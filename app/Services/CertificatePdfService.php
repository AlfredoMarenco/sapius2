<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\ScheduledCourse;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DompdfWrapper;
use Carbon\Carbon;

class CertificatePdfService
{
    public function formatSpanishDate(mixed $date = null): string
    {
        if (! $date) {
            $date = now();
        }

        $c = Carbon::parse($date);
        $meses = [
            1 => 'enero',
            2 => 'febrero',
            3 => 'marzo',
            4 => 'abril',
            5 => 'mayo',
            6 => 'junio',
            7 => 'julio',
            8 => 'agosto',
            9 => 'septiembre',
            10 => 'octubre',
            11 => 'noviembre',
            12 => 'diciembre',
        ];
        $mes = $meses[(int) $c->format('n')] ?? 'enero';

        return $c->format('d').' de '.$mes.' de '.$c->format('Y');
    }

    /**
     * @param  array<int, string>  $relativeCandidates
     */
    public function encodeImageBase64(array $relativeCandidates): ?string
    {
        foreach ($relativeCandidates as $relativePath) {
            $path = public_path($relativePath);
            if (is_file($path)) {
                $data = @file_get_contents($path);
                if ($data !== false) {
                    return 'data:image/png;base64,'.base64_encode($data);
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildDataForCertificate(Certificate $certificate): array
    {
        $certificate->loadMissing(['user', 'scheduledCourse.course', 'scheduledCourse.instructor']);

        $cohort = $certificate->scheduledCourse;
        $instructorName = trim((string) ($cohort?->instructor?->name ?? ''));

        return array_merge($this->brandAssets(), [
            'student_name' => $certificate->user?->name ?: 'N/A',
            'course_name' => $cohort?->course?->title ?: 'N/A',
            'cohort_code' => $cohort?->identificador,
            'instructor_name' => $instructorName !== '' ? $instructorName : 'Titular Académico Sapius',
            'issue_date' => $this->formatSpanishDate($certificate->fecha_emision),
            'validation_code' => $certificate->codigo_validacion,
            'verification_url' => rtrim((string) config('app.url'), '/'),
            'is_preview' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPreviewData(
        ?ScheduledCourse $cohort = null,
        ?string $studentName = null,
        ?string $instructorName = null,
    ): array {
        $cleanStudent = trim((string) $studentName);
        $cleanInstructor = trim((string) $instructorName);

        if ($cohort) {
            $cohort->loadMissing(['course', 'instructor']);
            $cohortInstructor = trim((string) ($cohort->instructor?->name ?? ''));

            return array_merge($this->brandAssets(), [
                'student_name' => $cleanStudent !== '' ? $cleanStudent : 'Dra. María Fernanda López Hernández',
                'course_name' => $cohort->course?->title ?: 'Curso de Preparación Académica Sapius',
                'cohort_code' => $cohort->identificador ?: 'GEN-2026-A',
                'instructor_name' => $cleanInstructor !== ''
                    ? $cleanInstructor
                    : ($cohortInstructor !== '' ? $cohortInstructor : 'Dr. Alejandro Méndez Solís'),
                'issue_date' => $this->formatSpanishDate(now()),
                'validation_code' => 'SAP-MUESTRA-26',
                'verification_url' => rtrim((string) config('app.url'), '/'),
                'is_preview' => true,
            ]);
        }

        return array_merge($this->brandAssets(), [
            'student_name' => $cleanStudent !== '' ? $cleanStudent : 'Dra. María Fernanda López Hernández',
            'course_name' => 'Curso Completo de Preparación EGEL Plus Medicina General',
            'cohort_code' => 'GEN-2026-A',
            'instructor_name' => $cleanInstructor !== '' ? $cleanInstructor : 'Dr. Alejandro Méndez Solís',
            'issue_date' => $this->formatSpanishDate(now()),
            'validation_code' => 'SAP-MUESTRA-26',
            'verification_url' => rtrim((string) config('app.url'), '/'),
            'is_preview' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function makePdf(array $data): DompdfWrapper
    {
        return Pdf::loadView('pdf.certificate', $data)
            ->setPaper('letter', 'landscape');
    }

    /**
     * @return array<string, ?string>
     */
    protected function brandAssets(): array
    {
        return [
            'logo_dark_base64' => $this->encodeImageBase64([
                'img/brand2026/logo-sapius-dark.png',
                'img/brand/logo.png',
                'img/logo-sapius.png',
                'img/logo.png',
            ]),
            'logo_light_base64' => $this->encodeImageBase64([
                'img/brand2026/logo-sapius-light.png',
            ]),
            'isotype_watermark_base64' => $this->encodeImageBase64([
                'img/brand2026/isotype-s-watermark.png',
                'img/icono-sapius.png',
            ]),
            'isotype_light_base64' => $this->encodeImageBase64([
                'img/brand2026/isotype-s-light.png',
            ]),
        ];
    }
}
