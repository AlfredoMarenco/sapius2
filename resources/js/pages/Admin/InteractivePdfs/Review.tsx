import React, { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, User, ZoomIn, ZoomOut } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Document, Page, pdfjs } from 'react-pdf';
import 'react-pdf/dist/Page/AnnotationLayer.css';
import 'react-pdf/dist/Page/TextLayer.css';

pdfjs.GlobalWorkerOptions.workerSrc = '/js/pdf.worker.min.js?v=6.3.289';

interface FieldConfig {
    id: string;
    name?: string;
    page: number;
    x: number;
    y: number;
    width: number;
    height: number;
    type: string;
    unit?: 'pt' | 'percent';
}

interface HighlightRect {
    id: string;
    page: number;
    x: number;
    y: number;
    width: number;
    height: number;
    color?: string;
    unit?: 'pt' | 'percent';
}

interface PageSize {
    width: number;
    height: number;
}

export default function Review({ material, student, answers, routePrefix = '/admin', backUrl = null }: any) {
    const courseId = material?.lesson?.course?.id || material?.lesson?.curso_id;
    const fallbackBackHref =
        routePrefix === '/instructor'
            ? courseId
                ? `/instructor/cursos/${courseId}/view`
                : '/instructor/cursos'
            : courseId
              ? `/admin/courses/${courseId}`
              : '/admin/courses';
    const backHref = backUrl || fallbackBackHref;

    const [numPages, setNumPages] = useState<number>(0);
    const [zoom, setZoom] = useState<number>(1.0);
    const [pageSizes, setPageSizes] = useState<Record<number, PageSize>>({});

    const fields: FieldConfig[] = Array.isArray(material.fields_config) ? material.fields_config : [];

    const isStructured = answers && typeof answers === 'object' && ('inputs' in answers || 'highlights' in answers);
    const studentInputs: Record<string, any> = isStructured ? answers.inputs || {} : answers || {};
    const studentHighlights: HighlightRect[] = isStructured && Array.isArray(answers.highlights) ? answers.highlights : [];
    const inkColor: string = isStructured && answers.color ? answers.color : '#0038a8';

    const answeredFieldsCount = fields.filter((field) => {
        const rawVal = studentInputs[field.id] ?? (field.name ? studentInputs[field.name] : '') ?? '';
        const text =
            typeof rawVal === 'object' && rawVal !== null
                ? String((rawVal as { value?: unknown }).value ?? '')
                : String(rawVal ?? '');
        return text.trim().length > 0;
    }).length;

    const onDocumentLoadSuccess = ({ numPages }: { numPages: number }) => {
        setNumPages(numPages);
    };

    const onPageLoadSuccess = (pageNumber: number, page: any) => {
        const viewport = page.getViewport ? page.getViewport({ scale: 1.0 }) : null;
        const w = viewport?.width || page.originalWidth || 612;
        const h = viewport?.height || page.originalHeight || 792;
        setPageSizes((prev) => ({
            ...prev,
            [pageNumber]: { width: w, height: h },
        }));
    };

    const getPercentStyle = (box: { x: number; y: number; width: number; height: number; unit?: string }, pageSize: PageSize) => {
        if (box.unit === 'percent') {
            return {
                left: `${box.x}%`,
                top: `${box.y}%`,
                width: `${box.width}%`,
                height: `${box.height}%`,
            };
        }

        return {
            left: `${(box.x / pageSize.width) * 100}%`,
            top: `${(box.y / pageSize.height) * 100}%`,
            width: `${(box.width / pageSize.width) * 100}%`,
            height: `${(box.height / pageSize.height) * 100}%`,
        };
    };

    return (
        <>
            <Head title={`Revisión: ${material.titulo} - ${student.name}`} />

            <div className="p-6 mx-auto h-[calc(100vh-80px)] flex flex-col">
                <div className="flex items-center justify-between mb-4 flex-shrink-0">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-neutral-900 flex items-center gap-2">
                            <User className="text-brand-blue" />
                            Revisión de Alumno: {student.nombre_completo || student.name || student.email}
                        </h1>
                        <p className="text-sm text-neutral-500">
                            Documento: {material.titulo} ·{' '}
                            <span className="font-semibold text-brand-blue">
                                {answeredFieldsCount} de {fields.length} campos contestados
                            </span>
                            {studentHighlights.length > 0 && ` · ${studentHighlights.length} resaltado(s)`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="flex items-center border rounded-lg bg-white px-2 py-1 gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="h-7 w-7"
                                onClick={() => setZoom((z) => Math.max(0.5, Number((z - 0.2).toFixed(2))))}
                            >
                                <ZoomOut className="w-4 h-4" />
                            </Button>
                            <span className="text-xs font-mono font-semibold w-12 text-center">
                                {Math.round(zoom * 100)}%
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="h-7 w-7"
                                onClick={() => setZoom((z) => Math.min(2.4, Number((z + 0.2).toFixed(2))))}
                            >
                                <ZoomIn className="w-4 h-4" />
                            </Button>
                        </div>
                        <Button variant="outline" asChild>
                            <Link href={backHref}>
                                <ArrowLeft className="w-4 h-4 mr-2" /> Volver
                            </Link>
                        </Button>
                    </div>
                </div>

                {!answers && (
                    <div className="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-800">
                        Este alumno aún no ha guardado respuestas para este PDF interactivo.
                    </div>
                )}

                {/* Main Area */}
                <div className="flex-1 flex flex-col overflow-hidden bg-neutral-800 rounded-lg relative">
                    <div className="p-6 overflow-auto w-full flex flex-col items-center gap-6">
                        <Document file={material.file_url} onLoadSuccess={onDocumentLoadSuccess}>
                            {Array.from({ length: numPages }, (_, idx) => idx + 1).map((pageNum) => {
                                const pageSize = pageSizes[pageNum] || { width: 612, height: 792 };
                                return (
                                    <div key={pageNum} className="relative shadow-2xl bg-white mb-6">
                                        <Page
                                            pageNumber={pageNum}
                                            scale={zoom}
                                            onLoadSuccess={(page) => onPageLoadSuccess(pageNum, page)}
                                            renderTextLayer={false}
                                            renderAnnotationLayer={false}
                                        />

                                        {/* Highlights overlay */}
                                        <div className="absolute inset-0 pointer-events-none">
                                            {studentHighlights
                                                .filter((h) => Number(h.page) === pageNum)
                                                .map((h) => (
                                                    <div
                                                        key={h.id}
                                                        className="absolute bg-yellow-300/45 border border-yellow-500/50 rounded-xs"
                                                        style={getPercentStyle(h, pageSize)}
                                                    />
                                                ))}
                                        </div>

                                        {/* Overlay displaying fields with student answers */}
                                        <div className="absolute inset-0 pointer-events-none">
                                            {fields
                                                .filter((f) => Number(f.page) === pageNum)
                                                .map((field) => {
                                                    const rawVal = studentInputs[field.id] ?? (field.name ? studentInputs[field.name] : '') ?? '';
                                                    const val =
                                                        typeof rawVal === 'object' && rawVal !== null
                                                            ? String((rawVal as { value?: unknown }).value ?? '')
                                                            : String(rawVal ?? '');
                                                    const fieldColor =
                                                        typeof rawVal === 'object' && rawVal !== null && (rawVal as { color?: string }).color
                                                            ? (rawVal as { color: string }).color
                                                            : inkColor;
                                                    return (
                                                        <div
                                                            key={field.id}
                                                            className="absolute bg-white/90 border border-brand-blue/30 p-1 overflow-y-auto"
                                                            style={{
                                                                ...getPercentStyle(field, pageSize),
                                                                color: fieldColor,
                                                            }}
                                                        >
                                                            <span className="text-sm font-medium pointer-events-auto whitespace-pre-wrap">
                                                                {val}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                        </div>
                                    </div>
                                );
                            })}
                        </Document>
                    </div>
                </div>
            </div>
        </>
    );
}

Review.layout = (page: React.ReactNode) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Panel de Control', href: '/admin' },
            { title: 'Cursos', href: '/admin/courses' },
            { title: 'Revisión PDF', href: '#' },
        ]}
    >
        {page}
    </AppLayout>
);
