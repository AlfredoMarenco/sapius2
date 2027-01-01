import { router } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    ExternalLink,
    FileText,
    FileUp,
    Loader2,
    RefreshCw,
    Trash2,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

export const MAX_GUIA_SIZE_BYTES = 50 * 1024 * 1024; // 50 MB (sincronizado con max:51200 en backend)

export interface GuiaInfo {
    id: number;
    original_name: string | null;
    display_name: string;
    size_bytes: number | null;
    exists_on_disk: boolean;
    updated_at: string | null;
    updated_at_label: string | null;
    uploaded_by_name: string | null;
    preview_url: string;
    delete_url: string;
}

export interface GuiaUploadProgress {
    percentage: number;
    loaded: number;
    total: number;
}

export function formatBytes(bytes?: number | null): string {
    if (!bytes || bytes <= 0) {
        return '';
    }
    const mb = bytes / (1024 * 1024);
    if (mb >= 1) {
        return `${mb.toFixed(1)} MB`;
    }
    const kb = bytes / 1024;
    return `${kb.toFixed(0)} KB`;
}

export function isGuidesCategoryName(categoryName?: string | null): boolean {
    if (!categoryName) {
        return false;
    }
    return categoryName
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .includes('guia');
}

export function GuiaStatusBadge({
    guiaInfo,
    isGuidesCategory,
}: {
    guiaInfo?: GuiaInfo | null;
    isGuidesCategory?: boolean;
}) {
    if (!isGuidesCategory && !guiaInfo) {
        return null;
    }

    if (guiaInfo) {
        if (!guiaInfo.exists_on_disk) {
            return (
                <Badge className="gap-1 border border-red-300 bg-red-50 text-[10px] text-red-700 hover:bg-red-50">
                    <AlertCircle className="h-2.5 w-2.5" />
                    Guía no hallada en disco
                </Badge>
            );
        }

        const sizeLabel = formatBytes(guiaInfo.size_bytes);
        return (
            <Badge
                className="gap-1 border border-emerald-200 bg-emerald-50 text-[10px] text-emerald-700 hover:bg-emerald-50"
                title={guiaInfo.display_name}
            >
                <FileText className="h-2.5 w-2.5" />
                {sizeLabel ? `Guía PDF · ${sizeLabel}` : 'Guía PDF cargada'}
            </Badge>
        );
    }

    return (
        <Badge className="gap-1 border border-amber-300 bg-amber-50 text-[10px] text-amber-800 hover:bg-amber-50">
            <AlertCircle className="h-2.5 w-2.5" />
            Sin guía PDF
        </Badge>
    );
}

interface GuiaFileFieldProps {
    currentGuia?: GuiaInfo | null;
    selectedFile: File | null;
    onSelectFile: (file: File | null) => void;
    onGuiaRemoved?: () => void;
    uploadProgress?: GuiaUploadProgress | null;
    isUploading?: boolean;
    error?: string | null;
    inputId?: string;
    compact?: boolean;
}

export function validateGuiaPdf(file: File): string | null {
    const isPdfMime = file.type === 'application/pdf';
    const isPdfExt = file.name.toLowerCase().endsWith('.pdf');
    if (!isPdfMime && !isPdfExt) {
        return 'El archivo debe ser un documento PDF válido (.pdf).';
    }
    if (file.size > MAX_GUIA_SIZE_BYTES) {
        return `El archivo pesa ${formatBytes(file.size)} y supera el límite máximo permitido de 50 MB.`;
    }
    return null;
}

export default function GuiaFileField({
    currentGuia = null,
    selectedFile,
    onSelectFile,
    onGuiaRemoved,
    uploadProgress = null,
    isUploading = false,
    error = null,
    inputId = 'guia_file',
    compact = false,
}: GuiaFileFieldProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [localError, setLocalError] = useState<string | null>(null);
    const [removing, setRemoving] = useState(false);

    const effectiveError = localError || error;
    const displaySize = formatBytes(currentGuia?.size_bytes);
    const selectedSize = formatBytes(selectedFile?.size);

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        setLocalError(null);
        const file = e.target.files?.[0] || null;
        if (!file) {
            onSelectFile(null);
            return;
        }
        const validationMessage = validateGuiaPdf(file);
        if (validationMessage) {
            setLocalError(validationMessage);
            onSelectFile(null);
            if (inputRef.current) {
                inputRef.current.value = '';
            }
            return;
        }
        onSelectFile(file);
    };

    const clearSelectedFile = () => {
        setLocalError(null);
        onSelectFile(null);
        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    const handleRemoveExisting = () => {
        if (!currentGuia || removing || isUploading) {
            return;
        }
        const confirmed = window.confirm(
            `¿Seguro que deseas quitar la guía "${currentGuia.display_name}" de esta cohorte? El archivo se borrará del servidor si ninguna otra cohorte lo utiliza.`,
        );
        if (!confirmed) {
            return;
        }
        setRemoving(true);
        setLocalError(null);
        router.delete(currentGuia.delete_url, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                toast.success('Guía PDF eliminada de esta cohorte.');
                onGuiaRemoved?.();
            },
            onError: () => {
                setLocalError('No se pudo eliminar la guía. Revisa tu conexión e intenta nuevamente.');
            },
            onFinish: () => setRemoving(false),
        });
    };

    return (
        <div
            className={`space-y-3 border-2 border-dashed border-brand-blue/25 bg-brand-blue/5 ${
                compact ? 'rounded-xl p-3.5' : 'col-span-2 rounded-2xl p-4'
            }`}
        >
            <div className="flex items-center justify-between gap-2">
                <Label
                    htmlFor={inputId}
                    className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy uppercase"
                >
                    <FileUp className="h-4 w-4 text-brand-blue" />
                    Archivo de Guía (Categoría Guías · Máx. 50 MB)
                </Label>
                {currentGuia && currentGuia.exists_on_disk && !selectedFile && (
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                        <CheckCircle2 className="h-3 w-3" /> Activa
                    </span>
                )}
            </div>

            {/* Tarjeta de guía actual ya cargada */}
            {currentGuia && (
                <div
                    className={`rounded-xl border p-3 ${
                        currentGuia.exists_on_disk
                            ? 'border-emerald-200 bg-white'
                            : 'border-red-300 bg-red-50'
                    }`}
                >
                    <div className="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex min-w-0 items-start gap-2.5">
                            <div
                                className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${
                                    currentGuia.exists_on_disk
                                        ? 'bg-emerald-50 text-emerald-600'
                                        : 'bg-red-100 text-red-600'
                                }`}
                            >
                                {currentGuia.exists_on_disk ? (
                                    <FileText className="h-4 w-4" />
                                ) : (
                                    <AlertCircle className="h-4 w-4" />
                                )}
                            </div>
                            <div className="min-w-0 space-y-0.5">
                                <p className="text-[10px] font-bold tracking-wider text-neutral-500 uppercase">
                                    Guía cargada actualmente
                                </p>
                                <p
                                    className="truncate text-xs font-bold text-brand-navy"
                                    title={currentGuia.display_name}
                                >
                                    {currentGuia.display_name}
                                </p>
                                <p className="text-[11px] text-neutral-500">
                                    {[
                                        displaySize || null,
                                        currentGuia.updated_at_label
                                            ? `Cargada: ${currentGuia.updated_at_label}`
                                            : null,
                                        currentGuia.uploaded_by_name
                                            ? `por ${currentGuia.uploaded_by_name}`
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                                {!currentGuia.exists_on_disk && (
                                    <p className="text-[11px] font-semibold text-red-700">
                                        El registro existe en la base de datos, pero el PDF no se encontró en disco. Sube el archivo de nuevo para restaurarlo.
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                            {currentGuia.exists_on_disk && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    asChild
                                    className="h-7 rounded-lg border-blue-200 px-2.5 text-[11px] font-semibold text-blue-700 hover:bg-blue-50"
                                >
                                    <a
                                        href={currentGuia.preview_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <ExternalLink className="mr-1 h-3 w-3" />
                                        Vista previa
                                    </a>
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={isUploading || removing}
                                onClick={() => inputRef.current?.click()}
                                className="h-7 rounded-lg px-2.5 text-[11px] font-semibold"
                            >
                                <RefreshCw className="mr-1 h-3 w-3" />
                                Reemplazar
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={isUploading || removing}
                                onClick={handleRemoveExisting}
                                className="h-7 rounded-lg border-red-200 px-2.5 text-[11px] font-semibold text-red-600 hover:bg-red-50 hover:text-red-700"
                            >
                                {removing ? (
                                    <Loader2 className="mr-1 h-3 w-3 animate-spin" />
                                ) : (
                                    <Trash2 className="mr-1 h-3 w-3" />
                                )}
                                Quitar
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {/* Input oculto si ya hay guía cargada, visible si no */}
            <input
                ref={inputRef}
                id={inputId}
                type="file"
                accept=".pdf,application/pdf"
                disabled={isUploading || removing}
                onChange={handleFileChange}
                className={
                    currentGuia && !selectedFile
                        ? 'hidden'
                        : 'block w-full cursor-pointer rounded-xl border border-neutral-200 bg-white px-3 py-2 text-xs text-neutral-700 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-brand-navy file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-brand-blue disabled:opacity-60'
                }
            />

            {/* Archivo nuevo pendiente de subir */}
            {selectedFile && (
                <div className="flex items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50/70 px-3 py-2">
                    <div className="min-w-0">
                        <p className="truncate text-xs font-semibold text-brand-navy">
                            {currentGuia ? 'Reemplazar por: ' : 'Listo para subir: '}
                            {selectedFile.name}
                        </p>
                        <p className="text-[11px] text-blue-700">
                            {selectedSize}
                            {!isUploading && ' · Se subirá al guardar los cambios'}
                        </p>
                    </div>
                    {!isUploading && (
                        <button
                            type="button"
                            onClick={clearSelectedFile}
                            className="rounded-lg p-1 text-neutral-500 hover:bg-blue-100 hover:text-neutral-800"
                            title="Cancelar selección"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    )}
                </div>
            )}

            {/* Barra de progreso real de subida */}
            {isUploading && selectedFile && (
                <div className="space-y-1.5 rounded-xl border border-blue-200 bg-white p-3">
                    <div className="flex items-center justify-between gap-2 text-xs font-semibold text-brand-navy">
                        <span className="flex items-center gap-1.5">
                            <Loader2 className="h-3.5 w-3.5 animate-spin text-brand-blue" />
                            {uploadProgress && uploadProgress.percentage >= 100
                                ? 'Procesando y guardando en el servidor...'
                                : `Subiendo guía PDF: ${uploadProgress?.percentage ?? 0}%`}
                        </span>
                        <span className="font-mono text-[11px] text-neutral-500">
                            {uploadProgress && uploadProgress.total > 0
                                ? `${formatBytes(uploadProgress.loaded)} / ${formatBytes(uploadProgress.total)}`
                                : selectedSize}
                        </span>
                    </div>
                    <div className="h-2 w-full overflow-hidden rounded-full bg-neutral-100">
                        <div
                            className="h-full rounded-full bg-brand-blue transition-all duration-200"
                            style={{ width: `${Math.min(100, Math.max(2, uploadProgress?.percentage ?? 2))}%` }}
                        />
                    </div>
                    <p className="text-[10px] text-neutral-500">
                        No cierres esta ventana hasta que finalice la carga.
                    </p>
                </div>
            )}

            {/* Error claro en rojo */}
            {effectiveError && (
                <div className="flex items-start gap-2 rounded-xl border border-red-300 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                    <span>{effectiveError}</span>
                </div>
            )}
        </div>
    );
}
