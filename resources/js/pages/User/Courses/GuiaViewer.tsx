import React, { useState, useMemo, useEffect, useRef, useCallback } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Bookmark,
    BookmarkCheck,
    BookOpen,
    ChevronLeft,
    ChevronRight,
    Columns2,
    Expand,
    FileText,
    List,
    Maximize2,
    Minimize2,
    RotateCcw,
    Shrink,
    Trash2,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Document, Page, pdfjs } from 'react-pdf';
import 'react-pdf/dist/Page/AnnotationLayer.css';
import 'react-pdf/dist/Page/TextLayer.css';
import { useAntiCheat } from '@/hooks/useAntiCheat';

pdfjs.GlobalWorkerOptions.workerSrc = '/js/pdf.worker.min.js?v=6.3.289';

interface GuiaViewerProps {
    scheduled: {
        id: number;
        identifier: string;
        title: string;
    };
    guia: {
        id: number;
        url?: string;
        stream_url: string;
    } | null;
}

interface OutlineEntry {
    title: string;
    pageNumber: number | null;
    level: number;
}

interface GuiaBookmark {
    page: number;
    label: string;
    createdAt: string;
}

type FitMode = 'height' | 'width' | 'manual';

export default function GuiaViewer({ scheduled, guia }: GuiaViewerProps) {
    const { auth } = usePage<any>().props;
    const userId = auth?.user?.id ?? '0';
    const userEmail = auth?.user?.email || auth?.user?.username || 'Alumno';
    const brandWatermark = 'SAPIUS® · PROPIEDAD INTELECTUAL';
    const studentWatermark = `LICENCIA: ${userEmail} · ID #${userId}`;

    const stateStorageKey = guia ? `sapius_guia_state_${userId}_${guia.id}` : null;
    const bookmarksStorageKey = guia ? `sapius_guia_bookmarks_${userId}_${guia.id}` : null;

    const savedState = useMemo(() => {
        if (!stateStorageKey || typeof window === 'undefined') return null;
        try {
            const raw = window.localStorage.getItem(stateStorageKey);
            return raw ? (JSON.parse(raw) as { page?: number; twoPage?: boolean; fitMode?: FitMode; zoom?: number }) : null;
        } catch {
            return null;
        }
    }, [stateStorageKey]);

    const [numPages, setNumPages] = useState(0);
    const [currentPage, setCurrentPage] = useState<number>(() => Math.max(1, Number(savedState?.page || 1)));
    const [resumedFromPage] = useState<number | null>(() => (savedState?.page && savedState.page > 1 ? savedState.page : null));
    const [showResumeBanner, setShowResumeBanner] = useState<boolean>(() => Boolean(savedState?.page && savedState.page > 1));

    const { isBlurred, Watermark, StrikeAlert } = useAntiCheat({
        enabled: true,
        watermarkText: `${userEmail} · ID #${userId}`,
        context: {
            screen: 'Visor de Guía PDF',
            screenType: 'guia',
            course: scheduled?.title || null,
            resource: scheduled?.title ? `Guía — ${scheduled.title}` : 'Guía PDF',
            locationDetail: numPages > 0 ? `Página ${currentPage} de ${numPages}` : `Página ${currentPage}`,
        },
    });

    const [zoom, setZoom] = useState<number>(() => Number(savedState?.zoom || 1.0));
    const [fitMode, setFitMode] = useState<FitMode>(() => savedState?.fitMode || 'height');
    const [reloadKey, setReloadKey] = useState(0);
    const [twoPageMode, setTwoPageMode] = useState<boolean>(() => (savedState?.twoPage !== undefined ? Boolean(savedState.twoPage) : true));
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [isTheaterMode, setIsTheaterMode] = useState(false);
    const [pageInput, setPageInput] = useState(String(currentPage));

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [sidebarTab, setSidebarTab] = useState<'outline' | 'bookmarks'>('outline');
    const [outline, setOutline] = useState<OutlineEntry[]>([]);
    const [bookmarks, setBookmarks] = useState<GuiaBookmark[]>(() => {
        if (!bookmarksStorageKey || typeof window === 'undefined') return [];
        try {
            const raw = window.localStorage.getItem(bookmarksStorageKey);
            return raw ? (JSON.parse(raw) as GuiaBookmark[]) : [];
        } catch {
            return [];
        }
    });
    const [bookmarkNote, setBookmarkNote] = useState('');

    const [viewportSize, setViewportSize] = useState({ width: 1000, height: 700 });
    const [pageNaturalSize, setPageNaturalSize] = useState({ width: 612, height: 792 });

    const viewerRef = useRef<HTMLDivElement>(null);
    const readingAreaRef = useRef<HTMLDivElement>(null);

    const effectiveTwoPageMode = twoPageMode && viewportSize.width >= 900;
    const step = effectiveTwoPageMode ? 2 : 1;

    const effectiveScale = useMemo(() => {
        if (fitMode === 'manual') return zoom;
        const availW = Math.max(320, viewportSize.width - (effectiveTwoPageMode ? 120 : 80));
        const availH = Math.max(320, viewportSize.height - 48);
        const targetPageW = effectiveTwoPageMode ? availW / 2 : availW;
        if (fitMode === 'width') {
            return Math.min(2.4, Math.max(0.45, Number((targetPageW / pageNaturalSize.width).toFixed(2))));
        }
        const scaleH = availH / pageNaturalSize.height;
        const scaleW = targetPageW / pageNaturalSize.width;
        return Math.min(2.4, Math.max(0.45, Number(Math.min(scaleH, scaleW).toFixed(2))));
    }, [fitMode, zoom, viewportSize, effectiveTwoPageMode, pageNaturalSize]);

    const goToPage = useCallback(
        (target: number) => {
            const clamped = Math.max(1, numPages > 0 ? Math.min(numPages, target) : target);
            setCurrentPage(clamped);
        },
        [numPages],
    );

    const goToPrev = useCallback(() => {
        setCurrentPage((p) => Math.max(1, p - step));
    }, [step]);

    const goToNext = useCallback(() => {
        if (!numPages) return;
        setCurrentPage((p) => {
            const next = p + step;
            return next > numPages ? p : next;
        });
    }, [numPages, step]);

    useEffect(() => {
        setPageInput(String(currentPage));
    }, [currentPage]);

    useEffect(() => {
        if (!stateStorageKey || typeof window === 'undefined') return;
        try {
            window.localStorage.setItem(
                stateStorageKey,
                JSON.stringify({ page: currentPage, twoPage: twoPageMode, fitMode, zoom }),
            );
        } catch {
            // Ignorar si localStorage está lleno o restringido
        }
    }, [stateStorageKey, currentPage, twoPageMode, fitMode, zoom]);

    useEffect(() => {
        if (!bookmarksStorageKey || typeof window === 'undefined') return;
        try {
            window.localStorage.setItem(bookmarksStorageKey, JSON.stringify(bookmarks));
        } catch {
            // Ignorar
        }
    }, [bookmarksStorageKey, bookmarks]);

    useEffect(() => {
        const el = readingAreaRef.current;
        if (!el || typeof ResizeObserver === 'undefined') return;
        const observer = new ResizeObserver((entries) => {
            for (const entry of entries) {
                setViewportSize({
                    width: entry.contentRect.width,
                    height: entry.contentRect.height,
                });
            }
        });
        observer.observe(el);
        return () => observer.disconnect();
    }, []);

    const toggleFullscreen = useCallback(async () => {
        if (!viewerRef.current) return;
        if (!document.fullscreenElement) {
            await viewerRef.current.requestFullscreen().catch(() => {});
        } else {
            await document.exitFullscreen().catch(() => {});
        }
    }, []);

    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement) return;
            if (e.key === 'ArrowLeft') goToPrev();
            if (e.key === 'ArrowRight') goToNext();
            if (e.key === 'Escape' && isTheaterMode && !document.fullscreenElement) setIsTheaterMode(false);
            if ((e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey && !e.altKey) {
                e.preventDefault();
                toggleFullscreen();
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [goToPrev, goToNext, isTheaterMode, toggleFullscreen]);

    useEffect(() => {
        const onFsChange = () => setIsFullscreen(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', onFsChange);
        return () => document.removeEventListener('fullscreenchange', onFsChange);
    }, []);

    const handleDocumentLoadSuccess = async (pdf: any) => {
        setNumPages(pdf.numPages || 0);
        if (currentPage > (pdf.numPages || 1)) {
            setCurrentPage(1);
        }
        try {
            const rawOutline = await pdf.getOutline();
            if (!Array.isArray(rawOutline) || rawOutline.length === 0) {
                setOutline([]);
                return;
            }
            const flattened: OutlineEntry[] = [];
            const walk = async (items: any[], level: number) => {
                for (const item of items) {
                    if (flattened.length >= 250) break;
                    let pageNumber: number | null = null;
                    try {
                        let dest = item.dest;
                        if (typeof dest === 'string') {
                            dest = await pdf.getDestination(dest);
                        }
                        if (Array.isArray(dest) && dest[0]) {
                            const idx = await pdf.getPageIndex(dest[0]);
                            pageNumber = idx + 1;
                        }
                    } catch {
                        pageNumber = null;
                    }
                    if (item.title) {
                        flattened.push({ title: String(item.title), pageNumber, level });
                    }
                    if (Array.isArray(item.items) && item.items.length > 0 && level < 2) {
                        await walk(item.items, level + 1);
                    }
                }
            };
            await walk(rawOutline, 0);
            setOutline(flattened);
        } catch {
            setOutline([]);
        }
    };

    const isCurrentBookmarked = bookmarks.some((b) => b.page === currentPage);

    const handleToggleBookmark = () => {
        if (isCurrentBookmarked) {
            setBookmarks((prev) => prev.filter((b) => b.page !== currentPage));
        } else {
            const label = bookmarkNote.trim() || `Página ${currentPage}`;
            setBookmarks((prev) =>
                [...prev, { page: currentPage, label, createdAt: new Date().toLocaleDateString('es-MX') }].sort(
                    (a, b) => a.page - b.page,
                ),
            );
            setBookmarkNote('');
        }
    };

    const pdfSource = useMemo(
        () =>
            guia
                ? {
                      url: guia.stream_url,
                      httpHeaders: {
                          'X-Sapius-Guia-Stream': '1',
                      },
                      withCredentials: true,
                  }
                : null,
        [guia],
    );

    const pdfOptions = useMemo(() => ({ withCredentials: true }), []);

    const lastVisiblePage = Math.min(numPages || currentPage, currentPage + (effectiveTwoPageMode ? 1 : 0));
    const readPercent = numPages > 0 ? Math.min(100, Math.round((lastVisiblePage / numPages) * 100)) : 0;

    return (
        <>
            <Head title={`Guía Digital - ${scheduled.title}`} />
            <StrikeAlert />
            <Watermark />

            <main
                className="w-full p-4 sm:p-6 lg:p-8 h-[calc(100vh-4rem)] flex flex-col select-none"
                onContextMenu={(e) => e.preventDefault()}
            >
                <div className="flex flex-wrap items-center justify-between gap-3 mb-4 shrink-0">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold text-neutral-900 flex items-center gap-2">
                            <BookOpen className="text-blue-600 shrink-0" />
                            <span>{scheduled.title}</span>
                        </h1>
                        <p className="text-xs sm:text-sm text-neutral-500">
                            Guía Digital Protegida · {scheduled.identifier || `Cohorte #${scheduled.id}`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {showResumeBanner && resumedFromPage && (
                            <div className="hidden sm:flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs text-blue-800">
                                <span>Continuando en pág. {resumedFromPage}</span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        goToPage(1);
                                        setShowResumeBanner(false);
                                    }}
                                    className="font-semibold underline hover:text-blue-950 inline-flex items-center gap-1 cursor-pointer"
                                >
                                    <RotateCcw className="w-3 h-3" /> Ir a portada
                                </button>
                            </div>
                        )}
                        <Button variant="outline" size="sm" asChild>
                            <Link href={`/alumno/curso/${scheduled.id}`}>
                                <ArrowLeft className="w-4 h-4 mr-1.5" /> Volver al curso
                            </Link>
                        </Button>
                    </div>
                </div>

                {!guia || !pdfSource ? (
                    <div className="flex-1 flex items-center justify-center rounded-xl border border-dashed border-neutral-300 bg-neutral-50 text-neutral-500">
                        No hay un archivo de guía publicado para esta cohorte todavía.
                    </div>
                ) : (
                    <div
                        ref={viewerRef}
                        className={`${
                            isTheaterMode && !isFullscreen
                                ? 'fixed inset-0 z-40 rounded-none'
                                : 'flex-1 rounded-xl'
                        } flex flex-col overflow-hidden bg-gradient-to-b from-neutral-900 via-neutral-800 to-neutral-900 relative shadow-xl border border-neutral-700/60`}
                        onContextMenu={(e) => e.preventDefault()}
                    >
                        {/* Barra superior de lectura */}
                        <div className="bg-neutral-950/90 backdrop-blur-sm border-b border-neutral-800 px-3 sm:px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-white shrink-0">
                            <div className="flex items-center gap-1.5 sm:gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className={`text-xs ${
                                        sidebarOpen
                                            ? 'bg-blue-600/25 text-blue-300 border border-blue-500/30'
                                            : 'text-neutral-200 hover:text-white hover:bg-neutral-800'
                                    }`}
                                    onClick={() => setSidebarOpen((v) => !v)}
                                    title="Índice y separadores"
                                >
                                    <List className="w-4 h-4 sm:mr-1.5" />
                                    <span className="hidden sm:inline">Índice</span>
                                </Button>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="text-neutral-200 hover:text-white hover:bg-neutral-800"
                                    disabled={currentPage <= 1}
                                    onClick={goToPrev}
                                >
                                    <ChevronLeft className="w-4 h-4 sm:mr-1" />
                                    <span className="hidden md:inline">Anterior</span>
                                </Button>

                                <form
                                    data-anticheat-allow-input="true"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        const parsed = parseInt(pageInput, 10);
                                        if (!isNaN(parsed) && parsed >= 1 && parsed <= (numPages || 1)) {
                                            setCurrentPage(parsed);
                                        }
                                    }}
                                    className="flex items-center gap-1.5 text-xs font-mono text-neutral-300"
                                >
                                    <span>Pág.</span>
                                    <input
                                        type="text"
                                        value={pageInput}
                                        onChange={(e) => setPageInput(e.target.value)}
                                        className="w-12 text-center bg-neutral-800 border border-neutral-700 rounded px-1.5 py-0.5 text-white focus:outline-none focus:border-blue-500"
                                    />
                                    <span>de {numPages || '--'}</span>
                                </form>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="text-neutral-200 hover:text-white hover:bg-neutral-800"
                                    disabled={!numPages || currentPage + (effectiveTwoPageMode ? 1 : 0) >= numPages}
                                    onClick={goToNext}
                                >
                                    <span className="hidden md:inline">Siguiente</span>
                                    <ChevronRight className="w-4 h-4 sm:ml-1" />
                                </Button>
                            </div>

                            <div className="flex items-center gap-1.5">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className={`text-xs ${
                                        isCurrentBookmarked
                                            ? 'bg-amber-500/20 text-amber-300 border border-amber-400/40'
                                            : 'text-neutral-300 hover:bg-neutral-800'
                                    }`}
                                    onClick={handleToggleBookmark}
                                    title={isCurrentBookmarked ? 'Quitar separador' : 'Guardar separador en esta página'}
                                >
                                    {isCurrentBookmarked ? (
                                        <BookmarkCheck className="w-3.5 h-3.5 sm:mr-1" />
                                    ) : (
                                        <Bookmark className="w-3.5 h-3.5 sm:mr-1" />
                                    )}
                                    <span className="hidden lg:inline">{isCurrentBookmarked ? 'Guardada' : 'Separador'}</span>
                                </Button>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className={`text-xs hidden sm:inline-flex ${
                                        effectiveTwoPageMode
                                            ? 'bg-blue-600/20 text-blue-300 border border-blue-500/30 hover:bg-blue-600/30'
                                            : 'text-neutral-300 hover:bg-neutral-800'
                                    }`}
                                    onClick={() => setTwoPageMode((v) => !v)}
                                    title={effectiveTwoPageMode ? 'Cambiar a 1 página' : 'Cambiar a modo libro (2 páginas)'}
                                >
                                    {effectiveTwoPageMode ? (
                                        <>
                                            <Columns2 className="w-3.5 h-3.5 mr-1.5" />
                                            Libro (2 págs)
                                        </>
                                    ) : (
                                        <>
                                            <FileText className="w-3.5 h-3.5 mr-1.5" />
                                            1 página
                                        </>
                                    )}
                                </Button>

                                <div className="h-4 w-px bg-neutral-700 mx-0.5" />

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className={`text-xs ${
                                        fitMode === 'height'
                                            ? 'bg-emerald-600/20 text-emerald-300 border border-emerald-500/30'
                                            : 'text-neutral-300 hover:bg-neutral-800'
                                    }`}
                                    onClick={() => setFitMode('height')}
                                    title="Ajustar automáticamente a la pantalla"
                                >
                                    Ajustar
                                </Button>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7 text-neutral-200 hover:text-white hover:bg-neutral-800"
                                    onClick={() => {
                                        setFitMode('manual');
                                        setZoom(Math.max(0.5, Number((effectiveScale - 0.15).toFixed(2))));
                                    }}
                                >
                                    <ZoomOut className="w-4 h-4" />
                                </Button>
                                <span className="text-xs font-mono w-11 text-center text-neutral-200">
                                    {Math.round(effectiveScale * 100)}%
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7 text-neutral-200 hover:text-white hover:bg-neutral-800"
                                    onClick={() => {
                                        setFitMode('manual');
                                        setZoom(Math.min(2.4, Number((effectiveScale + 0.15).toFixed(2))));
                                    }}
                                >
                                    <ZoomIn className="w-4 h-4" />
                                </Button>

                                <div className="h-4 w-px bg-neutral-700 mx-0.5" />

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className={`h-7 w-7 ${
                                        isTheaterMode ? 'text-blue-300 bg-blue-600/20' : 'text-neutral-200 hover:text-white hover:bg-neutral-800'
                                    }`}
                                    onClick={() => setIsTheaterMode((v) => !v)}
                                    title={isTheaterMode ? 'Salir de Modo Teatro' : 'Modo Teatro (expandir en ventana)'}
                                >
                                    {isTheaterMode ? <Shrink className="w-4 h-4" /> : <Expand className="w-4 h-4" />}
                                </Button>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="h-7 w-7 text-neutral-200 hover:text-white hover:bg-neutral-800"
                                    onClick={toggleFullscreen}
                                    title={isFullscreen ? 'Salir de pantalla completa (F)' : 'Pantalla completa (F)'}
                                >
                                    {isFullscreen ? <Minimize2 className="w-4 h-4" /> : <Maximize2 className="w-4 h-4" />}
                                </Button>
                            </div>
                        </div>

                        {/* Cuerpo con panel lateral + área de lectura */}
                        <div className="flex-1 flex overflow-hidden relative">
                            {sidebarOpen && (
                                <aside className="w-72 shrink-0 bg-neutral-950/95 border-r border-neutral-800 flex flex-col text-neutral-200 z-30">
                                    <div className="grid grid-cols-2 border-b border-neutral-800 text-xs font-semibold">
                                        <button
                                            type="button"
                                            onClick={() => setSidebarTab('outline')}
                                            className={`py-2.5 text-center cursor-pointer ${
                                                sidebarTab === 'outline' ? 'bg-neutral-900 text-blue-400 border-b-2 border-blue-500' : 'text-neutral-400 hover:text-white'
                                            }`}
                                        >
                                            Índice ({outline.length})
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setSidebarTab('bookmarks')}
                                            className={`py-2.5 text-center cursor-pointer ${
                                                sidebarTab === 'bookmarks' ? 'bg-neutral-900 text-amber-400 border-b-2 border-amber-500' : 'text-neutral-400 hover:text-white'
                                            }`}
                                        >
                                            Separadores ({bookmarks.length})
                                        </button>
                                    </div>

                                    {sidebarTab === 'outline' ? (
                                        <div className="flex-1 overflow-y-auto p-2 space-y-1">
                                            {outline.length === 0 ? (
                                                <p className="text-xs text-neutral-500 p-3 text-center">
                                                    Este PDF no incluye índice interactivo; usa el deslizador inferior o el número de página para saltar rápido.
                                                </p>
                                            ) : (
                                                outline.map((item, idx) => (
                                                    <button
                                                        key={idx}
                                                        type="button"
                                                        disabled={!item.pageNumber}
                                                        onClick={() => item.pageNumber && goToPage(item.pageNumber)}
                                                        style={{ paddingLeft: `${10 + item.level * 12}px` }}
                                                        className="w-full text-left pr-2 py-1.5 rounded text-xs hover:bg-neutral-800/80 flex items-center justify-between gap-2 disabled:opacity-40 cursor-pointer"
                                                    >
                                                        <span className="truncate">{item.title}</span>
                                                        {item.pageNumber && (
                                                            <span className="text-[10px] font-mono text-neutral-400 shrink-0">
                                                                {item.pageNumber}
                                                            </span>
                                                        )}
                                                    </button>
                                                ))
                                            )}
                                        </div>
                                    ) : (
                                        <div className="flex-1 flex flex-col overflow-hidden">
                                            <div data-anticheat-allow-input="true" className="p-2.5 border-b border-neutral-800 space-y-2">
                                                <input
                                                    type="text"
                                                    value={bookmarkNote}
                                                    onChange={(e) => setBookmarkNote(e.target.value)}
                                                    placeholder={`Nota para pág. ${currentPage} (opcional)`}
                                                    className="w-full rounded bg-neutral-900 border border-neutral-700 px-2.5 py-1.5 text-xs text-white focus:outline-none focus:border-amber-500"
                                                />
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="secondary"
                                                    className="w-full h-7 text-xs"
                                                    onClick={handleToggleBookmark}
                                                >
                                                    {isCurrentBookmarked ? 'Quitar separador actual' : `Guardar pág. ${currentPage}`}
                                                </Button>
                                            </div>
                                            <div className="flex-1 overflow-y-auto p-2 space-y-1.5">
                                                {bookmarks.length === 0 ? (
                                                    <p className="text-xs text-neutral-500 p-3 text-center">
                                                        Aún no guardas separadores.
                                                    </p>
                                                ) : (
                                                    bookmarks.map((bm) => (
                                                        <div
                                                            key={bm.page}
                                                            className="flex items-center justify-between gap-2 rounded bg-neutral-900/70 px-2.5 py-1.5 text-xs hover:bg-neutral-800"
                                                        >
                                                            <button
                                                                type="button"
                                                                onClick={() => goToPage(bm.page)}
                                                                className="flex-1 text-left truncate cursor-pointer"
                                                            >
                                                                <span className="font-mono text-amber-400 mr-1.5">p.{bm.page}</span>
                                                                <span>{bm.label}</span>
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setBookmarks((prev) => prev.filter((x) => x.page !== bm.page))
                                                                }
                                                                className="text-neutral-500 hover:text-rose-400 cursor-pointer"
                                                                title="Eliminar separador"
                                                            >
                                                                <Trash2 className="w-3.5 h-3.5" />
                                                            </button>
                                                        </div>
                                                    ))
                                                )}
                                            </div>
                                        </div>
                                    )}
                                </aside>
                            )}

                            {/* Área de lectura tipo libro */}
                            <div
                                ref={readingAreaRef}
                                className="flex-1 overflow-auto p-4 sm:p-6 flex justify-center items-center relative"
                            >
                                <button
                                    type="button"
                                    onClick={goToPrev}
                                    disabled={currentPage <= 1}
                                    className="hidden md:flex absolute left-4 top-1/2 -translate-y-1/2 z-20 w-10 h-14 items-center justify-center rounded-full bg-neutral-950/70 hover:bg-neutral-900 text-white border border-white/10 shadow-lg disabled:opacity-20 disabled:cursor-not-allowed transition-all cursor-pointer"
                                    title="Página anterior (←)"
                                >
                                    <ChevronLeft className="w-6 h-6" />
                                </button>

                                <div
                                    className={`anticheat-blackout relative shadow-[0_25px_60px_-15px_rgba(0,0,0,0.75)] rounded-sm bg-white [&_canvas]:pointer-events-none [&_canvas]:select-none ${
                                        isBlurred ? 'opacity-0 invisible blur-xl' : 'opacity-100 visible'
                                    }`}
                                >
                                    {/* Marca de agua forense dual permanente sobre las páginas del libro */}
                                    <div className="pointer-events-none absolute inset-0 z-20 overflow-hidden select-none flex flex-wrap items-center justify-around opacity-[0.07]">
                                        {Array.from({ length: 8 }).map((_, idx) => (
                                            <div key={idx} className="-rotate-30 whitespace-nowrap text-center font-extrabold tracking-wider text-neutral-900 m-6">
                                                <div className="text-[11px]">{brandWatermark}</div>
                                                <div className="text-[10px] opacity-85">{studentWatermark}</div>
                                            </div>
                                        ))}
                                    </div>
                                    <Document
                                        key={reloadKey}
                                        file={pdfSource}
                                        options={pdfOptions}
                                        onLoadSuccess={handleDocumentLoadSuccess}
                                        loading={
                                            <div className="p-16 text-center text-neutral-600 text-sm min-w-[340px]">
                                                Cargando guía digital...
                                            </div>
                                        }
                                        error={
                                            <div className="p-16 text-center space-y-3 min-w-[340px]">
                                                <p className="text-sm text-red-600 font-medium">
                                                    No se pudo cargar el documento PDF.
                                                </p>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => setReloadKey((k) => k + 1)}
                                                >
                                                    Reintentar
                                                </Button>
                                            </div>
                                        }
                                    >
                                        <div className="flex items-stretch justify-center bg-[#f8f6f1]">
                                            <div className="relative bg-white">
                                                <Page
                                                    pageNumber={currentPage}
                                                    scale={effectiveScale}
                                                    renderTextLayer={false}
                                                    renderAnnotationLayer={false}
                                                    onLoadSuccess={(page) => {
                                                        if (page?.originalWidth && page?.originalHeight) {
                                                            setPageNaturalSize({
                                                                width: page.originalWidth,
                                                                height: page.originalHeight,
                                                            });
                                                        }
                                                    }}
                                                />
                                                {effectiveTwoPageMode && currentPage + 1 <= numPages && (
                                                    <div className="pointer-events-none absolute inset-y-0 right-0 w-6 bg-gradient-to-l from-black/15 to-transparent" />
                                                )}
                                            </div>

                                            {effectiveTwoPageMode && currentPage + 1 <= numPages && (
                                                <div className="relative bg-white border-l border-neutral-300/80">
                                                    <div className="pointer-events-none absolute inset-y-0 left-0 w-6 bg-gradient-to-r from-black/15 to-transparent z-10" />
                                                    <Page
                                                        pageNumber={currentPage + 1}
                                                        scale={effectiveScale}
                                                        renderTextLayer={false}
                                                        renderAnnotationLayer={false}
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    </Document>
                                </div>

                                <button
                                    type="button"
                                    onClick={goToNext}
                                    disabled={!numPages || currentPage + (effectiveTwoPageMode ? 1 : 0) >= numPages}
                                    className="hidden md:flex absolute right-4 top-1/2 -translate-y-1/2 z-20 w-10 h-14 items-center justify-center rounded-full bg-neutral-950/70 hover:bg-neutral-900 text-white border border-white/10 shadow-lg disabled:opacity-20 disabled:cursor-not-allowed transition-all cursor-pointer"
                                    title="Página siguiente (→)"
                                >
                                    <ChevronRight className="w-6 h-6" />
                                </button>
                            </div>
                        </div>

                        {/* Barra de progreso y deslizador rápido */}
                        {numPages > 0 && (
                            <div
                                data-anticheat-allow-input="true"
                                className="bg-neutral-950/90 border-t border-neutral-800 px-4 py-1.5 flex items-center gap-3 text-[11px] text-neutral-400 shrink-0"
                            >
                                <input
                                    type="range"
                                    min={1}
                                    max={numPages}
                                    value={currentPage}
                                    onChange={(e) => goToPage(Number(e.target.value))}
                                    className="flex-1 h-1.5 accent-blue-500 cursor-pointer"
                                    title="Desliza para saltar a cualquier página"
                                />
                                <span className="font-mono shrink-0">{readPercent}% leído</span>
                            </div>
                        )}
                    </div>
                )}
            </main>
        </>
    );
}

GuiaViewer.layout = (page: React.ReactNode) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Mis Cursos', href: '/alumno' },
            { title: 'Guía Digital', href: '#' },
        ]}
    >
        {page}
    </AppLayout>
);
