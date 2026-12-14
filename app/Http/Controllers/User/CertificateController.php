<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\CertificatePdfService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class CertificateController extends Controller
{
    /**
     * Display a listing of the user's certificates.
     */
    public function index(CertificatePdfService $pdfService)
    {
        Certificate::ensureStorageReady();

        $certificates = Certificate::with(['scheduledCourse.course'])
            ->where('user_id', Auth::id())
            ->orderBy('fecha_emision', 'desc')
            ->get()
            ->map(function ($cert) use ($pdfService) {
                return [
                    'id' => $cert->id,
                    'course_title' => $cert->scheduledCourse && $cert->scheduledCourse->course ? $cert->scheduledCourse->course->title : 'Curso no disponible',
                    'cohort_id' => $cert->scheduledCourse ? $cert->scheduledCourse->identificador : 'N/A',
                    'validation_code' => $cert->codigo_validacion,
                    'issue_date' => $cert->fecha_emision ? $pdfService->formatSpanishDate($cert->fecha_emision) : null,
                ];
            });

        return Inertia::render('User/Certificates/Index', [
            'certificates' => $certificates,
        ]);
    }

    /**
     * Generate user's specific certificate as PDF stream.
     */
    public function download($id, CertificatePdfService $pdfService)
    {
        Certificate::ensureStorageReady();

        $certificate = Certificate::with(['user', 'scheduledCourse.course', 'scheduledCourse.instructor'])
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        $data = $pdfService->buildDataForCertificate($certificate);
        $filename = 'Certificado_'.str_replace(' ', '_', $data['course_name']).'_'.$data['validation_code'].'.pdf';

        return $pdfService->makePdf($data)->stream($filename);
    }
}
