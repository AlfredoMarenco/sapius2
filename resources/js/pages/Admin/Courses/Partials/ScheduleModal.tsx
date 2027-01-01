import { router } from '@inertiajs/react';
import {
    Calendar as CalendarIcon,
    DollarSign,
    User as UserIcon,
    Tag,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import GuiaFileField, {
    isGuidesCategoryName,
    type GuiaInfo,
    type GuiaUploadProgress,
} from '@/components/admin/GuiaFileField';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';

interface Instructor {
    id: number;
    first_name: string;
    last_name: string;
}

interface ScheduledCourse {
    id: number;
    instructor_id: number;
    start_date: string;
    end_date: string;
    fecha_inicio_venta?: string | null;
    fecha_fin_venta?: string | null;
    price: number;
    internal_id: string | null;
    is_active: boolean;
    guia_info?: GuiaInfo | null;
    msi_config?: {
        enabled: boolean;
        allowed_months?: number[] | null;
        allow_with_coupons: boolean;
    } | null;
    setting?: {
        modality?: 'synchronous' | 'asynchronous';
        is_in_review?: boolean;
        has_zoom_advisories?: boolean;
        includes_physical_material?: boolean;
        shipping_payment_mode?: 'included' | 'student_pays' | 'capped';
        shipping_max_covered_amount?: number | null;
        physical_material_notes?: string | null;
    } | null;
}

const MSI_MONTH_OPTIONS = [
    { months: 3, minAmount: 300 },
    { months: 6, minAmount: 600 },
    { months: 9, minAmount: 900 },
    { months: 12, minAmount: 1200 },
] as const;

interface Props {
    isOpen: boolean;
    onClose: () => void;
    course: {
        id: number;
        title: string;
        category?: { name: string } | null;
        default_setting?: {
            default_modality?: 'synchronous' | 'asynchronous' | null;
            is_in_review?: boolean;
            default_includes_physical_material?: boolean;
            default_package_preset_id?: number | null;
            allowed_delivery_modes?: 'both' | 'home_only' | 'classroom_only' | null;
            default_shipping_payment_mode?: 'included' | 'student_pays' | 'capped' | null;
            default_shipping_max_covered_amount?: number | null;
            default_physical_material_notes?: string | null;
        } | null;
    };
    instructors: Instructor[];
    initialData?: ScheduledCourse | null;
}

function toDateInputValue(raw?: string | null): string {
    if (!raw) {
        return '';
    }

    return String(raw).split('T')[0].split(' ')[0];
}

function ScheduleModalForm({
    onClose,
    course,
    instructors,
    initialData,
}: Omit<Props, 'isOpen'>) {
    const [instructorId, setInstructorId] = useState(
        initialData ? initialData.instructor_id.toString() : '',
    );
    const [startDate, setStartDate] = useState(
        initialData ? toDateInputValue(initialData.start_date) : '',
    );
    const [endDate, setEndDate] = useState(
        initialData ? toDateInputValue(initialData.end_date) : '',
    );
    const [fechaInicioVenta, setFechaInicioVenta] = useState(
        initialData ? toDateInputValue(initialData.fecha_inicio_venta) : '',
    );
    const [fechaFinVenta, setFechaFinVenta] = useState(
        initialData ? toDateInputValue(initialData.fecha_fin_venta) : '',
    );
    const [price, setPrice] = useState(
        initialData ? initialData.price.toString() : '',
    );
    const [internalId, setInternalId] = useState(initialData?.internal_id || '');
    const [isActive, setIsActive] = useState(
        initialData ? Boolean(initialData.is_active) : true,
    );
    const [msiEnabled, setMsiEnabled] = useState(
        Boolean(initialData?.msi_config?.enabled),
    );
    const [msiMonths, setMsiMonths] = useState<number[]>(
        Array.isArray(initialData?.msi_config?.allowed_months)
            ? initialData.msi_config.allowed_months
            : [3, 6],
    );
    const [msiAllowWithCoupons, setMsiAllowWithCoupons] = useState(
        initialData?.msi_config
            ? Boolean(initialData.msi_config.allow_with_coupons)
            : true,
    );
    const [guiaFile, setGuiaFile] = useState<File | null>(null);
    const [uploadProgress, setUploadProgress] = useState<GuiaUploadProgress | null>(null);
    const [networkError, setNetworkError] = useState<string | null>(null);
    const [guiaRemovedLocally, setGuiaRemovedLocally] = useState(false);
    const [modality, setModality] = useState<'synchronous' | 'asynchronous'>(
        initialData?.setting
            ? initialData.setting.modality === 'asynchronous'
                ? 'asynchronous'
                : 'synchronous'
            : course.default_setting?.default_modality === 'asynchronous'
              ? 'asynchronous'
              : 'synchronous',
    );
    const [isInReview, setIsInReview] = useState<boolean>(
        initialData?.setting
            ? Boolean(initialData.setting.is_in_review)
            : Boolean(course.default_setting?.is_in_review),
    );
    const [includesPhysicalMaterial, setIncludesPhysicalMaterial] = useState<boolean>(
        initialData?.setting
            ? Boolean(initialData.setting.includes_physical_material)
            : Boolean(course.default_setting?.default_includes_physical_material),
    );
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const isGuidesCategory = isGuidesCategoryName(course.category?.name);
    const activeGuia = guiaRemovedLocally ? null : (initialData?.guia_info ?? null);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});
        setNetworkError(null);
        setUploadProgress(null);

        const formData = new FormData();
        formData.append('instructor_id', instructorId);
        formData.append('start_date', startDate);
        formData.append('end_date', endDate);
        formData.append('fecha_inicio_venta', fechaInicioVenta);
        formData.append('fecha_fin_venta', fechaFinVenta);
        formData.append('price', price);
        formData.append('internal_id', internalId);
        formData.append('is_active', isActive ? '1' : '0');
        formData.append('msi_enabled', msiEnabled ? '1' : '0');
        formData.append('msi_allow_with_coupons', msiAllowWithCoupons ? '1' : '0');
        formData.append('modality', modality);
        formData.append('is_in_review', isInReview ? '1' : '0');
        formData.append('includes_physical_material', includesPhysicalMaterial ? '1' : '0');
        if (msiEnabled) {
            msiMonths.forEach((m) => formData.append('msi_months[]', String(m)));
        }

        if (isGuidesCategory && guiaFile) {
            formData.append('guia_file', guiaFile);
        }

        const handleProgress = (progress?: { percentage?: number; loaded?: number; total?: number }) => {
            if (!progress || !guiaFile) {
                return;
            }
            const loaded = Number(progress.loaded ?? 0);
            const total = Number(progress.total ?? guiaFile.size ?? 0);
            const percentage =
                progress.percentage !== undefined
                    ? Math.round(progress.percentage)
                    : total > 0
                      ? Math.round((loaded / total) * 100)
                      : 0;
            setUploadProgress({ percentage, loaded, total });
        };

        const handleFailure = (message: string) => {
            setNetworkError(message);
            toast.error(message);
        };

        const targetUrl = initialData
            ? `/admin/schedules/${initialData.id}`
            : `/admin/courses/${course.id}/schedules`;

        if (initialData) {
            formData.append('_method', 'PUT');
        }

        router.post(targetUrl, formData, {
            forceFormData: true,
            preserveScroll: true,
            onProgress: handleProgress,
            onSuccess: () => {
                toast.success(
                    initialData
                        ? 'Programación actualizada correctamente'
                        : 'Nueva programación activada',
                );
                onClose();
            },
            onError: (errs) => {
                const typedErrors = errs as Record<string, string>;
                setErrors(typedErrors);
                if (typedErrors.guia_file) {
                    toast.error(typedErrors.guia_file);
                }
            },
            onHttpException: (response) => {
                const status = response?.status;
                if (status === 413) {
                    handleFailure('El PDF supera el límite de tamaño permitido por el servidor (413). No se guardaron los cambios.');
                } else {
                    handleFailure(`El servidor devolvió un error inesperado (${status || 'HTTP'}) al subir el archivo. Verifica tu conexión y vuelve a intentar.`);
                }
                return false;
            },
            onNetworkError: () => {
                handleFailure('Se perdió la conexión o se agotó el tiempo de espera durante la subida. La programación NO se actualizó con el nuevo PDF; intenta nuevamente.');
            },
            onFinish: () => {
                setProcessing(false);
                setUploadProgress(null);
            },
        });
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-5 bg-white p-6 sm:p-8">
            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                {/* Instructor */}
                <div className="sm:col-span-2 space-y-2">
                    <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                        <UserIcon className="h-3.5 w-3.5" /> Instructor Titular
                    </Label>
                    <Select value={instructorId} onValueChange={setInstructorId}>
                        <SelectTrigger className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold focus:ring-brand-blue">
                            <SelectValue placeholder="Seleccionar instructor" />
                        </SelectTrigger>
                        <SelectContent className="rounded-2xl border-2">
                            {instructors.map((instructor) => (
                                <SelectItem
                                    key={instructor.id}
                                    value={instructor.id.toString()}
                                    className="rounded-xl p-3 font-bold"
                                >
                                    {instructor.first_name} {instructor.last_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {errors.instructor_id && (
                        <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                            {errors.instructor_id}
                        </p>
                    )}
                </div>

                {/* Course Dates */}
                <div className="space-y-2">
                    <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                        <CalendarIcon className="h-3.5 w-3.5" /> Fecha de Inicio
                    </Label>
                    <Input
                        type="date"
                        value={startDate}
                        onChange={(e) => setStartDate(e.target.value)}
                        className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold"
                    />
                    {errors.start_date && (
                        <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                            {errors.start_date}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                        <CalendarIcon className="h-3.5 w-3.5" /> Fecha de Expiración
                    </Label>
                    <Input
                        type="date"
                        value={endDate}
                        onChange={(e) => setEndDate(e.target.value)}
                        className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold"
                    />
                    {errors.end_date && (
                        <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                            {errors.end_date}
                        </p>
                    )}
                </div>

                {/* Sale Dates */}
                <div className="space-y-2">
                    <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                        <CalendarIcon className="h-3.5 w-3.5" /> Inicio de Venta
                    </Label>
                    <Input
                        type="date"
                        value={fechaInicioVenta}
                        onChange={(e) => setFechaInicioVenta(e.target.value)}
                        className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold"
                    />
                    {errors.fecha_inicio_venta && (
                        <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                            {errors.fecha_inicio_venta}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                        <CalendarIcon className="h-3.5 w-3.5" /> Fin de Venta
                    </Label>
                    <Input
                        type="date"
                        value={fechaFinVenta}
                        onChange={(e) => setFechaFinVenta(e.target.value)}
                        className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold"
                    />
                    {errors.fecha_fin_venta && (
                        <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                            {errors.fecha_fin_venta}
                        </p>
                    )}
                </div>

                {/* Price & ID */}
                <div className="sm:col-span-2 grid grid-cols-1 gap-5 sm:grid-cols-3">
                    <div className="space-y-2">
                        <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                            <DollarSign className="h-3.5 w-3.5" /> Precio Sugerido (MXN)
                        </Label>
                        <Input
                            type="number"
                            step="0.01"
                            value={price}
                            onChange={(e) => setPrice(e.target.value)}
                            placeholder="0.00"
                            className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold"
                        />
                        {errors.price && (
                            <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                                {errors.price}
                            </p>
                        )}
                    </div>

                    <div className="sm:col-span-2 space-y-2">
                        <Label className="flex items-center gap-2 text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                            <Tag className="h-3.5 w-3.5" /> ID Interno / Folio
                        </Label>
                        <Input
                            value={internalId}
                            onChange={(e) => setInternalId(e.target.value)}
                            placeholder="OPCIONAL"
                            className="h-12 rounded-2xl border-2 border-gray-100 bg-gray-50/30 font-bold"
                        />
                        {errors.internal_id && (
                            <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                                {errors.internal_id}
                            </p>
                        )}
                    </div>
                </div>

                {/* Optional Guia File when category is Guias */}
                {(isGuidesCategory || activeGuia) && (
                    <GuiaFileField
                        currentGuia={activeGuia}
                        selectedFile={guiaFile}
                        onSelectFile={(file) => {
                            setGuiaFile(file);
                            setNetworkError(null);
                            setErrors((prev) => ({ ...prev, guia_file: '' }));
                        }}
                        onGuiaRemoved={() => setGuiaRemovedLocally(true)}
                        uploadProgress={uploadProgress}
                        isUploading={processing}
                        error={errors.guia_file || networkError}
                        inputId="schedule_modal_guia_file"
                    />
                )}

                {/* Active Toggle */}
                <div className="col-span-2 flex items-center justify-between rounded-[2rem] border-2 border-brand-navy/5 bg-brand-navy/5 p-5">
                    <div className="space-y-1">
                        <Label className="text-xs font-black tracking-tight text-brand-navy uppercase">
                            Activar inmediatamente
                        </Label>
                        <p className="text-[10px] font-bold tracking-widest text-gray-400 uppercase italic">
                            Hacer visible en el catálogo de alumnos.
                        </p>
                    </div>
                    <Switch checked={isActive} onCheckedChange={(val) => setIsActive(val)} />
                </div>

                {/* Review Mode Toggle */}
                <div className="col-span-2 flex items-center justify-between rounded-[2rem] border-2 border-amber-200 bg-amber-50/50 p-5">
                    <div className="space-y-1 pr-3">
                        <Label className="text-xs font-black tracking-tight text-amber-900 uppercase">
                            Modo Revisión (Solo alumnos inscritos)
                        </Label>
                        <p className="text-[10px] font-bold tracking-wider text-amber-800/80">
                            Oculta esta cohorte del catálogo público y checkout; solo accesible para alumnos inscritos manualmente.
                        </p>
                    </div>
                    <Switch checked={isInReview} onCheckedChange={(val) => setIsInReview(val)} />
                </div>

                {/* Modalidad y Material Físico */}
                <div className="col-span-2 space-y-3 rounded-[2rem] border-2 border-teal-100 bg-teal-50/40 p-5">
                    <div className="space-y-1">
                        <Label className="text-xs font-black tracking-tight text-brand-navy uppercase">
                            Modalidad del Curso
                        </Label>
                        <div className="grid grid-cols-2 gap-2 pt-1">
                            <button
                                type="button"
                                onClick={() => setModality('synchronous')}
                                className={`rounded-xl border px-3 py-2 text-xs font-bold transition-colors ${
                                    modality === 'synchronous'
                                        ? 'border-sky-600 bg-sky-600 text-white'
                                        : 'border-neutral-200 bg-white text-neutral-700'
                                }`}
                            >
                                Sincrónico (Con Zoom)
                            </button>
                            <button
                                type="button"
                                onClick={() => setModality('asynchronous')}
                                className={`rounded-xl border px-3 py-2 text-xs font-bold transition-colors ${
                                    modality === 'asynchronous'
                                        ? 'border-amber-600 bg-amber-600 text-white'
                                        : 'border-neutral-200 bg-white text-neutral-700'
                                }`}
                            >
                                Asincrónico (Sin Zoom)
                            </button>
                        </div>
                    </div>
                    <div className="flex items-center justify-between gap-3 pt-1">
                        <div className="space-y-0.5">
                            <Label className="text-xs font-bold text-brand-navy">
                                Incluye material didáctico físico
                            </Label>
                            <p className="text-[10px] font-medium text-gray-500">
                                Habilita el envío de kit o guía impresa para esta cohorte.
                            </p>
                        </div>
                        <Switch
                            checked={includesPhysicalMaterial}
                            onCheckedChange={(val) => setIncludesPhysicalMaterial(val)}
                        />
                    </div>
                </div>

                {/* MSI (Meses Sin Intereses) Configuration */}
                <div className="col-span-2 space-y-4 rounded-[2rem] border-2 border-indigo-100 bg-indigo-50/40 p-5">
                    <div className="flex items-center justify-between gap-3">
                        <div className="space-y-1">
                            <Label className="text-xs font-black tracking-tight text-brand-navy uppercase">
                                Meses Sin Intereses (OpenPay)
                            </Label>
                            <p className="text-[10px] font-semibold text-gray-500">
                                Sapius absorbe la comisión. Aplica solo a tarjetas de crédito participantes.
                            </p>
                        </div>
                        <Switch checked={msiEnabled} onCheckedChange={(val) => setMsiEnabled(val)} />
                    </div>

                    {msiEnabled && (
                        <div className="space-y-4 border-t border-indigo-100 pt-3">
                            <div className="space-y-2">
                                <Label className="text-[10px] font-black tracking-widest text-brand-navy/70 uppercase">
                                    Plazos Permitidos
                                </Label>
                                <div className="grid grid-cols-2 gap-2">
                                    {MSI_MONTH_OPTIONS.map((opt) => {
                                        const checked = msiMonths.includes(opt.months);
                                        const numericPrice = Number(price) || 0;
                                        const belowMin = numericPrice > 0 && numericPrice < opt.minAmount;

                                        return (
                                            <button
                                                key={opt.months}
                                                type="button"
                                                onClick={() =>
                                                    setMsiMonths((prev) =>
                                                        prev.includes(opt.months)
                                                            ? prev.filter((m) => m !== opt.months)
                                                            : [...prev, opt.months].sort((a, b) => a - b),
                                                    )
                                                }
                                                className={`flex items-center justify-between rounded-xl border px-3 py-2 text-left text-xs font-bold transition-colors ${
                                                    checked
                                                        ? 'border-indigo-500 bg-indigo-600 text-white shadow-xs'
                                                        : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50'
                                                }`}
                                            >
                                                <span>{opt.months} MSI</span>
                                                <span className={`text-[10px] font-medium ${checked ? 'text-indigo-100' : 'text-gray-400'}`}>
                                                    mín. ${opt.minAmount}
                                                    {belowMin && checked ? ' ⚠' : ''}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                                {errors.msi_months && (
                                    <p className="text-[10px] font-black tracking-widest text-destructive uppercase">
                                        {errors.msi_months}
                                    </p>
                                )}
                                {Number(price) > 0 &&
                                    msiMonths.some(
                                        (m) => Number(price) < (MSI_MONTH_OPTIONS.find((o) => o.months === m)?.minAmount ?? 0),
                                    ) && (
                                        <p className="text-[11px] font-medium text-amber-700">
                                            Aviso: El precio actual (${Number(price).toFixed(2)}) es menor al mínimo oficial de uno o más plazos seleccionados; esos plazos se ocultarán en checkout.
                                        </p>
                                    )}
                            </div>

                            <div className="flex items-center justify-between rounded-xl border border-indigo-100 bg-white px-3.5 py-2.5">
                                <div className="space-y-0.5">
                                    <Label className="text-xs font-bold text-brand-navy">
                                        ¿Permitir MSI con cupones de descuento?
                                    </Label>
                                    <p className="text-[10px] text-gray-500">
                                        Si está desactivado, al aplicar un cupón solo se permitirá 1 exhibición.
                                    </p>
                                </div>
                                <Switch
                                    checked={msiAllowWithCoupons}
                                    onCheckedChange={(val) => setMsiAllowWithCoupons(val)}
                                />
                            </div>
                        </div>
                    )}
                </div>
                {networkError && !isGuidesCategory && !activeGuia && (
                    <div className="col-span-2 rounded-xl border border-red-300 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                        {networkError}
                    </div>
                )}
            </div>

            <DialogFooter className="pt-2">
                <Button
                    type="button"
                    variant="ghost"
                    disabled={processing}
                    onClick={onClose}
                    className="rounded-2xl text-[10px] font-black tracking-widest uppercase"
                >
                    Cancelar
                </Button>
                <Button
                    type="submit"
                    disabled={processing}
                    className="h-12 rounded-2xl bg-brand-navy px-8 text-[10px] font-black tracking-widest uppercase shadow-xl shadow-brand-navy/10 hover:bg-brand-blue"
                >
                    {processing
                        ? uploadProgress && guiaFile
                            ? `Subiendo ${uploadProgress.percentage}%...`
                            : 'Guardando...'
                        : initialData
                          ? 'Actualizar Programación'
                          : 'Publicar Programación'}
                </Button>
            </DialogFooter>
        </form>
    );
}

export default function ScheduleModal({
    isOpen,
    onClose,
    course,
    instructors,
    initialData,
}: Props) {
    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="max-h-[90vh] overflow-y-auto overflow-x-hidden rounded-[2rem] border-2 border-gray-100 p-0 shadow-2xl sm:max-w-[720px] [&>button]:hidden">
                <div className="relative overflow-hidden bg-brand-navy p-7 text-white">
                    <div className="absolute top-[-20%] right-[-10%] h-40 w-40 rounded-full bg-brand-coral/20 blur-3xl" />
                    <DialogHeader className="relative z-10">
                        <DialogTitle className="text-2xl leading-none font-black tracking-tight uppercase">
                            {initialData
                                ? 'Editar Programación'
                                : 'Programar Nueva Edición'}
                        </DialogTitle>
                        <DialogDescription className="mt-2 text-[10px] font-black tracking-widest text-white/60 uppercase">
                            Curso: {course.title}
                        </DialogDescription>
                    </DialogHeader>
                    <button
                        type="button"
                        onClick={onClose}
                        className="absolute top-6 right-6 flex h-10 w-10 items-center justify-center rounded-2xl bg-white/10 text-white/60 transition-all hover:bg-white/20 hover:text-white"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {isOpen && (
                    <ScheduleModalForm
                        key={`${initialData?.id ?? 'new'}`}
                        onClose={onClose}
                        course={course}
                        instructors={instructors}
                        initialData={initialData}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
