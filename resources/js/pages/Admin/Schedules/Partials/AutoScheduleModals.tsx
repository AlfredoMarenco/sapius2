import { useEffect, useMemo, useState } from 'react';
import {
    AlertTriangle,
    Calendar,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Copy,
    FileUp,
    Info,
    Loader2,
    Search,
    Wand2,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import {
    extractScheduleEntriesFromPdf,
    generateSequentialDatesForModules,
    mapDatesFromSourceCohort,
    matchPdfEntriesToModules,
    resolveLessonCloseDate,
    type ClosingDateConfig,
    type LessonDateProposal,
    type PdfExtractionResult,
    type ScheduleModuleShape,
    type SourceCohortSchedule,
} from '@/lib/pdfScheduleParser';
import { toast } from 'sonner';

interface ClosingRulePanelProps {
    closing: ClosingDateConfig;
    onChange: (next: ClosingDateConfig) => void;
    detectedExamDateYmd?: string | null;
}

function ClosingRulePanel({ closing, onChange, detectedExamDateYmd }: ClosingRulePanelProps) {
    return (
        <div className="space-y-3 rounded-xl border border-neutral-200 bg-neutral-50/70 p-4 dark:border-neutral-800 dark:bg-neutral-900/50">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <Label className="text-xs font-bold text-neutral-700 dark:text-neutral-200">
                        Fecha de cierre general (todas las clases)
                    </Label>
                    <Input
                        type="date"
                        value={closing.globalCloseDateYmd}
                        onChange={(e) => onChange({ ...closing, globalCloseDateYmd: e.target.value })}
                        className="h-9 bg-white text-xs font-semibold dark:bg-neutral-900"
                    />
                    {detectedExamDateYmd && (
                        <p className="text-[11px] text-neutral-500">
                            Fecha de examen detectada en PDF: <span className="font-semibold">{detectedExamDateYmd}</span>
                        </p>
                    )}
                </div>

                <div className="flex flex-col justify-center space-y-2">
                    <div className="flex items-center gap-2.5">
                        <Switch
                            id="split-themes-close"
                            checked={closing.splitThemesClose}
                            onCheckedChange={(checked) =>
                                onChange({
                                    ...closing,
                                    splitThemesClose: checked,
                                    themesCloseDateYmd: closing.themesCloseDateYmd || closing.globalCloseDateYmd,
                                })
                            }
                        />
                        <Label htmlFor="split-themes-close" className="cursor-pointer text-xs font-semibold">
                            Cerrar módulos de temas antes de Simuladores globales
                        </Label>
                    </div>
                    {closing.splitThemesClose && (
                        <div className="space-y-1">
                            <Label className="text-[11px] text-neutral-500">
                                Fecha de cierre para Temas (módulos regulares)
                            </Label>
                            <Input
                                type="date"
                                value={closing.themesCloseDateYmd}
                                onChange={(e) => onChange({ ...closing, themesCloseDateYmd: e.target.value })}
                                className="h-8 bg-white text-xs font-semibold dark:bg-neutral-900"
                            />
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

interface PdfScheduleImportModalProps {
    isOpen: boolean;
    onClose: () => void;
    modules: ScheduleModuleShape[];
    defaultStartYmd: string;
    defaultEndYmd: string;
    onApply: (proposals: LessonDateProposal[]) => void;
}

export function PdfScheduleImportModal({
    isOpen,
    onClose,
    modules,
    defaultStartYmd,
    defaultEndYmd,
    onApply,
}: PdfScheduleImportModalProps) {
    const [parsing, setParsing] = useState(false);
    const [fileName, setFileName] = useState<string | null>(null);
    const [extraction, setExtraction] = useState<PdfExtractionResult | null>(null);
    const [proposals, setProposals] = useState<LessonDateProposal[]>([]);
    const [showIgnored, setShowIgnored] = useState(false);
    const [closing, setClosing] = useState<ClosingDateConfig>({
        globalCloseDateYmd: defaultEndYmd || '',
        splitThemesClose: false,
        themesCloseDateYmd: '',
    });

    useEffect(() => {
        if (isOpen) {
            setClosing({
                globalCloseDateYmd: defaultEndYmd || '',
                splitThemesClose: false,
                themesCloseDateYmd: '',
            });
        }
    }, [isOpen, defaultEndYmd]);

    const fallbackYear = useMemo(() => {
        const ref = defaultStartYmd || defaultEndYmd;
        if (ref && /^\d{4}/.test(ref)) {
            return Number(ref.slice(0, 4));
        }
        return new Date().getFullYear();
    }, [defaultStartYmd, defaultEndYmd]);

    const handleFileSelect = async (file: File | null) => {
        if (!file) return;
        setParsing(true);
        setFileName(file.name);
        try {
            const res = await extractScheduleEntriesFromPdf(file, fallbackYear);
            setExtraction(res);

            const effectiveClose = closing.globalCloseDateYmd || res.detectedExamDateYmd || '';
            const nextClosing: ClosingDateConfig = {
                ...closing,
                globalCloseDateYmd: effectiveClose,
            };
            setClosing(nextClosing);

            if (res.entries.length === 0) {
                toast.error('No se detectaron fechas ni texto seleccionable en este PDF.');
                setProposals([]);
                return;
            }

            const matched = matchPdfEntriesToModules(res.entries, modules, nextClosing);
            setProposals(matched);
            toast.success(`PDF leído (${res.totalPages} págs.): ${res.entries.length} filas detectadas.`);
        } catch (err) {
            console.error(err);
            toast.error('No se pudo leer el archivo PDF. Verifica que sea un PDF válido con texto.');
        } finally {
            setParsing(false);
        }
    };

    const handleClosingChange = (nextClosing: ClosingDateConfig) => {
        setClosing(nextClosing);
        setProposals((prev) =>
            prev.map((p) => {
                if (!p.openDateYmd) return p;
                return {
                    ...p,
                    closeDateYmd: resolveLessonCloseDate(p.moduleTitle, p.openDateYmd, nextClosing),
                };
            }),
        );
    };

    const activePdfEntries = useMemo(
        () => (extraction?.entries || []).filter((e) => !e.isInformational),
        [extraction],
    );
    const ignoredPdfEntries = useMemo(
        () => (extraction?.entries || []).filter((e) => e.isInformational),
        [extraction],
    );

    const stats = useMemo(() => {
        let high = 0;
        let medium = 0;
        let unmatched = 0;
        for (const p of proposals) {
            if (p.confidence === 'high') high++;
            else if (p.confidence === 'medium') medium++;
            else unmatched++;
        }
        return { total: proposals.length, high, medium, unmatched };
    }, [proposals]);

    const handleSelectPdfEntryForLesson = (lessonId: number, entryIndexStr: string) => {
        if (!entryIndexStr) {
            setProposals((prev) =>
                prev.map((p) =>
                    p.lessonId === lessonId
                        ? { ...p, matchedEntryIndex: null, matchedPdfLabel: null, confidence: 'unmatched' }
                        : p,
                ),
            );
            return;
        }
        const entryIndex = Number(entryIndexStr);
        const entry = activePdfEntries.find((e) => e.index === entryIndex);
        if (!entry) return;

        setProposals((prev) =>
            prev.map((p) => {
                if (p.lessonId !== lessonId) return p;
                return {
                    ...p,
                    matchedEntryIndex: entry.index,
                    matchedPdfLabel: `${entry.rawDateLabel} · ${entry.coreLabel}`,
                    openDateYmd: entry.dateYmd,
                    closeDateYmd: resolveLessonCloseDate(p.moduleTitle, entry.dateYmd, closing),
                    confidence: 'high',
                };
            }),
        );
    };

    const handleManualDateEdit = (lessonId: number, field: 'openDateYmd' | 'closeDateYmd', val: string) => {
        setProposals((prev) =>
            prev.map((p) => (p.lessonId === lessonId ? { ...p, [field]: val || null } : p)),
        );
    };

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92vh] max-w-5xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-lg font-bold">
                        <FileUp className="h-5 w-5 text-blue-600" />
                        Importar fechas desde PDF de Cronograma
                    </DialogTitle>
                    <DialogDescription className="text-xs">
                        El PDF se lee al vuelo en tu navegador (no ocupa espacio en el servidor).{' '}
                        <strong className="text-neutral-800 dark:text-neutral-200">
                            Solo se programarán las fechas; ningún título ni orden será modificado.
                        </strong>
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    {/* Selector de PDF */}
                    <div className="flex flex-col items-start justify-between gap-3 rounded-xl border-2 border-dashed border-blue-200 bg-blue-50/40 p-4 sm:flex-row sm:items-center dark:border-blue-900/50 dark:bg-blue-950/20">
                        <div className="space-y-1">
                            <p className="text-xs font-bold text-neutral-800 dark:text-neutral-100">
                                {fileName ? `Archivo cargado: ${fileName}` : 'Selecciona el PDF del cronograma (Canva, Word, etc.)'}
                            </p>
                            <p className="text-[11px] text-neutral-500">
                                Se ignoran automáticamente filas de asesorías en vivo, días de repaso y examen final.
                            </p>
                        </div>
                        <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-blue-700">
                            {parsing ? <Loader2 className="h-4 w-4 animate-spin" /> : <FileUp className="h-4 w-4" />}
                            {parsing ? 'Leyendo PDF...' : fileName ? 'Cambiar PDF' : 'Elegir archivo PDF'}
                            <input
                                type="file"
                                accept="application/pdf,.pdf"
                                className="hidden"
                                onChange={(e) => handleFileSelect(e.target.files?.[0] ?? null)}
                            />
                        </label>
                    </div>

                    <ClosingRulePanel
                        closing={closing}
                        onChange={handleClosingChange}
                        detectedExamDateYmd={extraction?.detectedExamDateYmd}
                    />

                    {proposals.length > 0 && (
                        <>
                            {/* Contadores semáforo */}
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant="outline" className="text-xs font-semibold">
                                    Total clases: {stats.total}
                                </Badge>
                                <Badge className="border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-50">
                                    <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                                    Coincidencia alta: {stats.high}
                                </Badge>
                                {stats.medium > 0 && (
                                    <Badge className="border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-50">
                                        <AlertTriangle className="mr-1 h-3.5 w-3.5" />
                                        Revisar sugerencia: {stats.medium}
                                    </Badge>
                                )}
                                {stats.unmatched > 0 && (
                                    <Badge variant="outline" className="text-neutral-500">
                                        Sin fecha en PDF: {stats.unmatched}
                                    </Badge>
                                )}
                            </div>

                            {/* Tabla de vista previa */}
                            <div className="max-h-[40vh] overflow-y-auto rounded-xl border border-neutral-200 dark:border-neutral-800">
                                <table className="w-full text-left text-xs">
                                    <thead className="sticky top-0 z-10 bg-neutral-100 text-[11px] font-bold text-neutral-600 uppercase dark:bg-neutral-900 dark:text-neutral-300">
                                        <tr>
                                            <th className="px-3 py-2.5">Módulo / Clase en Sapius (intacto)</th>
                                            <th className="px-3 py-2.5">Fila detectada en PDF</th>
                                            <th className="w-36 px-3 py-2.5">Fecha Apertura</th>
                                            <th className="w-36 px-3 py-2.5">Fecha Cierre</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-100 dark:divide-neutral-800">
                                        {proposals.map((p) => (
                                            <tr
                                                key={p.lessonId}
                                                className={
                                                    p.confidence === 'medium'
                                                        ? 'bg-amber-50/60 dark:bg-amber-950/20'
                                                        : p.confidence === 'unmatched'
                                                          ? 'bg-neutral-50/70 dark:bg-neutral-900/30'
                                                          : 'bg-white dark:bg-neutral-950'
                                                }
                                            >
                                                <td className="px-3 py-2">
                                                    <div className="font-semibold text-neutral-900 dark:text-neutral-100">
                                                        {p.lessonTitle}
                                                    </div>
                                                    <div className="text-[10px] text-neutral-500">{p.moduleTitle}</div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <select
                                                        value={p.matchedEntryIndex !== null ? String(p.matchedEntryIndex) : ''}
                                                        onChange={(e) => handleSelectPdfEntryForLesson(p.lessonId, e.target.value)}
                                                        className="h-8 w-full max-w-[260px] rounded-md border border-neutral-200 bg-white px-2 text-[11px] dark:border-neutral-700 dark:bg-neutral-900"
                                                    >
                                                        <option value="">— Sin asignar (mantener actual) —</option>
                                                        {activePdfEntries.map((entry) => (
                                                            <option key={entry.index} value={String(entry.index)}>
                                                                {entry.dateYmd} · {entry.coreLabel}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Input
                                                        type="date"
                                                        value={p.openDateYmd || ''}
                                                        onChange={(e) => handleManualDateEdit(p.lessonId, 'openDateYmd', e.target.value)}
                                                        className="h-8 text-xs"
                                                    />
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Input
                                                        type="date"
                                                        value={p.closeDateYmd || ''}
                                                        onChange={(e) => handleManualDateEdit(p.lessonId, 'closeDateYmd', e.target.value)}
                                                        className="h-8 text-xs"
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {ignoredPdfEntries.length > 0 && (
                                <div className="rounded-xl border border-neutral-200 bg-neutral-50/50 dark:border-neutral-800 dark:bg-neutral-900/30">
                                    <button
                                        type="button"
                                        onClick={() => setShowIgnored((v) => !v)}
                                        className="flex w-full items-center justify-between px-3.5 py-2 text-xs font-semibold text-neutral-600 dark:text-neutral-300"
                                    >
                                        <span className="flex items-center gap-1.5">
                                            <Info className="h-3.5 w-3.5 text-blue-500" />
                                            Filas informativas del PDF ignoradas automáticamente ({ignoredPdfEntries.length})
                                        </span>
                                        {showIgnored ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
                                    </button>
                                    {showIgnored && (
                                        <div className="max-h-32 overflow-y-auto border-t border-neutral-200 px-3.5 py-2 text-[11px] text-neutral-500 dark:border-neutral-800">
                                            {ignoredPdfEntries.map((item) => (
                                                <div key={item.index} className="py-0.5">
                                                    <span className="font-mono font-semibold">{item.dateYmd}</span> · {item.informationalReason} ({item.coreLabel})
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            )}
                        </>
                    )}
                </div>

                <DialogFooter className="gap-2 pt-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        disabled={proposals.length === 0}
                        onClick={() => {
                            onApply(proposals);
                            onClose();
                        }}
                        className="bg-blue-600 text-white hover:bg-blue-700"
                    >
                        Aplicar fechas a la tabla
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

interface SequentialScheduleModalProps {
    isOpen: boolean;
    onClose: () => void;
    modules: ScheduleModuleShape[];
    defaultStartYmd: string;
    defaultEndYmd: string;
    onApply: (proposals: LessonDateProposal[]) => void;
}

const WEEKDAY_LABELS = [
    { day: 1, label: 'Lun' },
    { day: 2, label: 'Mar' },
    { day: 3, label: 'Mié' },
    { day: 4, label: 'Jue' },
    { day: 5, label: 'Vie' },
    { day: 6, label: 'Sáb' },
    { day: 0, label: 'Dom' },
];

export function SequentialScheduleModal({
    isOpen,
    onClose,
    modules,
    defaultStartYmd,
    defaultEndYmd,
    onApply,
}: SequentialScheduleModalProps) {
    const [startDateYmd, setStartDateYmd] = useState(defaultStartYmd || '');
    const [stepDays, setStepDays] = useState(1);
    const [activeWeekdays, setActiveWeekdays] = useState<number[]>([1, 2, 3, 4, 5, 6, 0]);
    const [closing, setClosing] = useState<ClosingDateConfig>({
        globalCloseDateYmd: defaultEndYmd || '',
        splitThemesClose: false,
        themesCloseDateYmd: '',
    });

    useEffect(() => {
        if (isOpen) {
            setStartDateYmd(defaultStartYmd || new Date().toISOString().slice(0, 10));
            setClosing({
                globalCloseDateYmd: defaultEndYmd || '',
                splitThemesClose: false,
                themesCloseDateYmd: '',
            });
        }
    }, [isOpen, defaultStartYmd, defaultEndYmd]);

    const toggleDay = (d: number) => {
        setActiveWeekdays((prev) => (prev.includes(d) ? prev.filter((x) => x !== d) : [...prev, d]));
    };

    const preview = useMemo(() => {
        if (!startDateYmd) return [];
        return generateSequentialDatesForModules(modules, {
            startDateYmd,
            stepDays,
            activeWeekdays,
            closing,
        });
    }, [modules, startDateYmd, stepDays, activeWeekdays, closing]);

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-lg font-bold">
                        <Wand2 className="h-5 w-5 text-indigo-600" />
                        Autoprogramar fechas por secuencia diaria
                    </DialogTitle>
                    <DialogDescription className="text-xs">
                        Ideal cuando aún no tienes PDF: asigna apertura consecutiva a cada clase sin modificar ningún título.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-bold">Fecha de apertura de la 1ª clase</Label>
                            <Input
                                type="date"
                                value={startDateYmd}
                                onChange={(e) => setStartDateYmd(e.target.value)}
                                className="h-9 text-xs font-semibold"
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label className="text-xs font-bold">Cada cuántos días abrir la siguiente</Label>
                            <Input
                                type="number"
                                min={1}
                                max={30}
                                value={stepDays}
                                onChange={(e) => setStepDays(Math.max(1, Number(e.target.value) || 1))}
                                className="h-9 text-xs font-semibold"
                            />
                        </div>
                    </div>

                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Label className="text-xs font-bold">Días permitidos para apertura</Label>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => setActiveWeekdays([1, 2, 3, 4, 5, 6, 0])}
                                    className="text-[11px] font-semibold text-blue-600 hover:underline"
                                >
                                    Todos los días
                                </button>
                                <span className="text-neutral-300">|</span>
                                <button
                                    type="button"
                                    onClick={() => setActiveWeekdays([1, 2, 3, 4, 5, 6])}
                                    className="text-[11px] font-semibold text-blue-600 hover:underline"
                                >
                                    Saltar domingos
                                </button>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-1.5">
                            {WEEKDAY_LABELS.map((w) => {
                                const active = activeWeekdays.includes(w.day);
                                return (
                                    <button
                                        key={w.day}
                                        type="button"
                                        onClick={() => toggleDay(w.day)}
                                        className={`rounded-lg border px-3 py-1.5 text-xs font-bold transition-colors ${
                                            active
                                                ? 'border-indigo-600 bg-indigo-600 text-white'
                                                : 'border-neutral-200 bg-white text-neutral-600 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-300'
                                        }`}
                                    >
                                        {w.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <ClosingRulePanel closing={closing} onChange={setClosing} />

                    {preview.length > 0 && (
                        <div className="rounded-xl border border-indigo-200 bg-indigo-50/50 px-4 py-3 text-xs text-indigo-900 dark:border-indigo-900/50 dark:bg-indigo-950/20 dark:text-indigo-200">
                            Se programarán <strong>{preview.length} clases</strong>: primera apertura{' '}
                            <strong>{preview[0].openDateYmd}</strong>, última apertura{' '}
                            <strong>{preview[preview.length - 1].openDateYmd}</strong>.
                        </div>
                    )}
                </div>

                <DialogFooter className="gap-2 pt-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        disabled={preview.length === 0}
                        onClick={() => {
                            onApply(preview);
                            onClose();
                        }}
                        className="bg-indigo-600 text-white hover:bg-indigo-700"
                    >
                        Aplicar fechas a la tabla
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

interface CopyCohortScheduleModalProps {
    isOpen: boolean;
    onClose: () => void;
    modules: ScheduleModuleShape[];
    sourceCohorts: SourceCohortSchedule[];
    onApply: (proposals: LessonDateProposal[]) => void;
}

export function CopyCohortScheduleModal({
    isOpen,
    onClose,
    modules,
    sourceCohorts,
    onApply,
}: CopyCohortScheduleModalProps) {
    const [search, setSearch] = useState('');
    const [selectedCohortId, setSelectedCohortId] = useState<number | null>(null);

    const filteredCohorts = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return sourceCohorts;
        return sourceCohorts.filter(
            (c) =>
                c.course_title.toLowerCase().includes(q) ||
                c.internal_id.toLowerCase().includes(q),
        );
    }, [sourceCohorts, search]);

    const selectedCohort = useMemo(
        () => sourceCohorts.find((c) => c.id === selectedCohortId) ?? null,
        [sourceCohorts, selectedCohortId],
    );

    const preview = useMemo(() => {
        if (!selectedCohort) return [];
        return mapDatesFromSourceCohort(selectedCohort.entries, modules);
    }, [selectedCohort, modules]);

    const matchedCount = useMemo(
        () => preview.filter((p) => p.confidence !== 'unmatched').length,
        [preview],
    );

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-lg font-bold">
                        <Copy className="h-5 w-5 text-emerald-600" />
                        Copiar fechas desde otra cohorte programada
                    </DialogTitle>
                    <DialogDescription className="text-xs">
                        Ideal para cursos duplicados (ej. copiar de Premium a Asincrónico). Solo copia las fechas de apertura y cierre.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="relative">
                        <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-neutral-400" />
                        <Input
                            placeholder="Buscar cohorte origen por nombre o identificador..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="h-9 pl-9 text-xs"
                        />
                    </div>

                    <div className="max-h-56 space-y-1.5 overflow-y-auto rounded-xl border border-neutral-200 p-2 dark:border-neutral-800">
                        {filteredCohorts.length === 0 ? (
                            <p className="py-6 text-center text-xs text-neutral-500">
                                No hay otras cohortes con fechas programadas disponibles.
                            </p>
                        ) : (
                            filteredCohorts.map((c) => {
                                const active = c.id === selectedCohortId;
                                return (
                                    <button
                                        key={c.id}
                                        type="button"
                                        onClick={() => setSelectedCohortId(c.id)}
                                        className={`flex w-full items-center justify-between rounded-lg border px-3 py-2.5 text-left transition-colors ${
                                            active
                                                ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/30'
                                                : 'border-transparent hover:bg-neutral-50 dark:hover:bg-neutral-900'
                                        }`}
                                    >
                                        <div className="min-w-0 pr-3">
                                            <p className="truncate text-xs font-bold text-neutral-900 dark:text-neutral-100">
                                                {c.course_title}
                                            </p>
                                            <p className="text-[11px] text-neutral-500">
                                                {c.internal_id}
                                                {c.start_date && c.end_date ? ` · ${c.start_date} al ${c.end_date}` : ''}
                                            </p>
                                        </div>
                                        <Badge variant="outline" className="shrink-0 text-[10px]">
                                            {c.scheduled_lessons_count} clases
                                        </Badge>
                                    </button>
                                );
                            })
                        )}
                    </div>

                    {selectedCohort && (
                        <div className="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/60 px-4 py-3 text-xs text-emerald-900 dark:border-emerald-900/40 dark:bg-emerald-950/20 dark:text-emerald-200">
                            <Calendar className="h-4 w-4 shrink-0 text-emerald-600" />
                            <span>
                                Coincidencias encontradas: <strong>{matchedCount} de {preview.length} clases</strong> recibirán sus fechas desde{' '}
                                <strong>{selectedCohort.course_title}</strong>.
                            </span>
                        </div>
                    )}
                </div>

                <DialogFooter className="gap-2 pt-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        disabled={!selectedCohort || matchedCount === 0}
                        onClick={() => {
                            onApply(preview);
                            onClose();
                        }}
                        className="bg-emerald-600 text-white hover:bg-emerald-700"
                    >
                        Copiar fechas a la tabla
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
