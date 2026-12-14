import React, { useRef, useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Maximize2, User, ZoomIn, ZoomOut } from 'lucide-react';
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
    const [zoom, setZoom] = useState<number>(1.25);
    const [pageSizes, setPageSizes] = useState<Record<number, PageSize>>({});
    const [activeFieldId, setActiveFieldId] = useState<string | null>(null);
    const viewerRef = useRef<HTMLDivElement | null>(null);
    const pageRefs = useRef<Record<number, HTMLDivElement | null>>({});

    const fields: FieldConfig[] = Array.isArray(material.fields_config) ? material.fields_config : [];

    const isStructured = answers && typeof answers === 'object' && ('inputs' in answers || 'highlights' in answers);
    const studentInputs: Record<string, any> = isStructured ? answers.inputs || {} : answers || {};
    const studentHighlights: HighlightRect[] = isStructured && Array.isArray(answers.highlights) ? answers.highlights : [];
    const inkColor: string = isStructured && answers.color ? answers.color : '#0038a8';

    const extractFieldAnswer = (field: FieldConfig) => {
        const rawVal = studentInputs[field.id] ?? (field.name ? studentInputs[field.name] : '') ?? '';
        const text =
            typeof rawVal === 'object' && rawVal !== null
                ? String((rawVal as { value?: unknown }).value ?? '')
                : String(rawVal ?? '');
        const color =
            typeof rawVal === 'object' && rawVal !== null && (rawVal as { color?: string }).color
                ? (rawVal as { color: string }).color
                : inkColor;
        return {
            text,
            color,
            hasAnswer: text.trim().length > 0,
        };
    };

    const answeredFieldsCount = fields.filter((field) => extractFieldAnswer(field).hasAnswer).length;

    const fitToWidth = () => {
        const availWidth = viewerRef.current?.clientWidth || 0;
        const baseWidth = pageSizes[1]?.width || 612;
        if (availWidth > 120) {
            const nextZoom = Math.min(2.2, Math.max(0.75, Number(((availWidth - 64) / baseWidth).toFixed(2))));
            setZoom(nextZoom);
        }
    };

    const jumpToField = (field: FieldConfig) => {
        setActiveFieldId(field.id);
        pageRefs.current[Number(field.page)]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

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

            <div className="w-full p-4 sm:p-6 lg:p-8 h-[calc(100vh-4rem)] flex flex-col">
                <div className="flex flex-wrap items-center justify-between gap-3 mb-4 flex-shrink-0">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-neutral-900 dark:text-neutral-100 flex items-center gap-2">
                            <User className="text-brand-blue dark:text-sky-400" />
                            Revisión de Alumno: {student.nombre_completo || student.name || student.email}
                        </h1>
                        <p className="text-sm text-neutral-500 dark:text-neutral-400">
                            Documento: {material.titulo} ·{' '}
                            <span className="font-semibold text-brand-blue dark:text-sky-400">
                                {answeredFieldsCount} de {fields.length} campos contestados
                            </span>
                            {studentHighlights.length > 0 && ` · ${studentHighlights.length} resaltado(s)`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="flex items-center border dark:border-neutral-700 rounded-lg bg-white dark:bg-neutral-900 px-2 py-1 gap-1">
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
                            <div className="h-4 w-px bg-neutral-200 dark:bg-neutral-700 mx-0.5" />
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-7 px-2 text-xs font-medium text-neutral-700 dark:text-neutral-200"
                                onClick={fitToWidth}
                                title="Ajustar al ancho disponible"
                            >
                                <Maximize2 className="w-3.5 h-3.5 mr-1" />
                                Ajustar ancho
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
                <div className="flex-1 flex flex-col lg:flex-row gap-4 overflow-hidden">
                    <div
                        ref={viewerRef}
                        className="flex-1 flex flex-col overflow-hidden bg-neutral-800 rounded-xl relative min-w-0"
                    >
                        <div className="p-4 sm:p-6 overflow-auto w-full flex flex-col items-center gap-6">
                            <Document file={material.file_url} onLoadSuccess={onDocumentLoadSuccess}>
                                {Array.from({ length: numPages }, (_, idx) => idx + 1).map((pageNum) => {
                                    const pageSize = pageSizes[pageNum] || { width: 612, height: 792 };
                                    return (
                                        <div
                                            key={pageNum}
                                            ref={(el) => {
                                                pageRefs.current[pageNum] = el;
                                            }}
                                            className="relative shadow-2xl bg-white mb-6"
                                        >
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
                                                        const { text: val, color: fieldColor, hasAnswer } = extractFieldAnswer(field);
                                                        const pxHeight =
                                                            field.unit === 'percent'
                                                                ? (field.height / 100) * pageSize.height * zoom
                                                                : field.height * zoom;
                                                        const isCompact = pxHeight < 34;
                                                        const computedFontSize = isCompact
                                                            ? Math.max(9.5, Math.min(13, pxHeight * 0.56))
                                                            : Math.max(11, Math.min(14, zoom * 12));
                                                        const isActive = activeFieldId === field.id;

                                                        if (!hasAnswer) {
                                                            return (
                                                                <div
                                                                    key={field.id}
                                                                    className={`absolute border border-dashed rounded-xs transition-colors ${
                                                                        isActive
                                                                            ? 'border-brand-blue bg-blue-50/50 ring-2 ring-brand-blue z-20'
                                                                            : 'border-neutral-400/50 bg-neutral-100/20'
                                                                    }`}
                                                                    style={getPercentStyle(field, pageSize)}
                                                                    title={`${field.name || 'Campo'}: Sin respuesta`}
                                                                />
                                                            );
                                                        }

                                                        return (
                                                            <div
                                                                key={field.id}
                                                                title={val}
                                                                className={`absolute pointer-events-auto rounded-xs transition-all ${
                                                                    isCompact
                                                                        ? 'flex items-center overflow-hidden hover:overflow-visible hover:z-30 hover:w-auto hover:min-w-full hover:bg-white hover:shadow-md'
                                                                        : 'overflow-y-auto p-1.5'
                                                                } ${
                                                                    isActive
                                                                        ? 'ring-2 ring-brand-blue bg-blue-50/95 z-20 border border-brand-blue'
                                                                        : 'bg-white/92 border border-brand-blue/40 shadow-2xs'
                                                                }`}
                                                                style={{
                                                                    ...getPercentStyle(field, pageSize),
                                                                    color: fieldColor,
                                                                    padding: isCompact ? '0px 4px' : undefined,
                                                                    lineHeight: isCompact ? 1.15 : 1.3,
                                                                    fontSize: `${computedFontSize}px`,
                                                                }}
                                                            >
                                                                <span
                                                                    className={`font-medium ${
                                                                        isCompact ? 'whitespace-nowrap' : 'whitespace-pre-wrap break-words'
                                                                    }`}
                                                                >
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

                    {/* Right Sidebar: Full Answers Summary */}
                    <aside className="w-full lg:w-80 xl:w-96 shrink-0 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl flex flex-col overflow-hidden shadow-xs max-h-64 lg:max-h-none">
                        <div className="px-4 py-3 border-b border-neutral-100 dark:border-neutral-800 flex items-center justify-between bg-neutral-50/70 dark:bg-neutral-800/60">
                            <h2 className="text-sm font-semibold text-neutral-900 dark:text-neutral-100">Respuestas del Alumno</h2>
                            <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-brand-blue/10 text-brand-blue dark:bg-sky-500/15 dark:text-sky-300">
                                {answeredFieldsCount}/{fields.length}
                            </span>
                        </div>
                        <div className="flex-1 overflow-y-auto p-3 space-y-2.5">
                            {fields.length === 0 ? (
                                <p className="text-xs text-neutral-400 text-center py-6">
                                    Este documento no tiene campos configurados.
                                </p>
                            ) : (
                                fields.map((field, index) => {
                                    const { text: val, color: fieldColor, hasAnswer } = extractFieldAnswer(field);
                                    const isActive = activeFieldId === field.id;
                                    return (
                                        <button
                                            key={field.id}
                                            type="button"
                                            onClick={() => jumpToField(field)}
                                            className={`w-full text-left rounded-lg border p-2.5 transition-colors ${
                                                isActive
                                                    ? 'border-brand-blue bg-blue-50/60 dark:bg-sky-950/40 ring-1 ring-brand-blue/30'
                                                    : 'border-neutral-200 dark:border-neutral-800 hover:border-neutral-300 dark:hover:border-neutral-700 hover:bg-neutral-50/80 dark:hover:bg-neutral-800/60'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-2 mb-1">
                                                <span className="text-xs font-semibold text-neutral-700 dark:text-neutral-200 truncate">
                                                    #{index + 1} · {field.name || `Campo ${index + 1}`}
                                                </span>
                                                <span className="text-[10px] font-medium px-1.5 py-0.5 rounded bg-neutral-100 dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 shrink-0">
                                                    Pág. {field.page}
                                                </span>
                                            </div>
                                            {hasAnswer ? (
                                                <p
                                                    className="text-sm font-medium whitespace-pre-wrap break-words rounded px-1.5 py-0.5 dark:bg-white/95"
                                                    style={{ color: fieldColor }}
                                                >
                                                    {val}
                                                </p>
                                            ) : (
                                                <p className="text-xs italic text-neutral-400">Sin respuesta</p>
                                            )}
                                        </button>
                                    );
                                })
                            )}
                        </div>
                    </aside>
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
