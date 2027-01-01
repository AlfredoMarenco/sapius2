/**
 * Administración de cohortes programadas (`cursos_programados`).
 * Gestiona creación, estado activo/revisión, filtros, meses sin intereses (OpenPay)
 * y configuración de modalidad/envío físico por cohorte.
 */
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import GuiaFileField, {
    GuiaStatusBadge,
    type GuiaInfo,
    type GuiaUploadProgress,
} from '@/components/admin/GuiaFileField';
import { 
    CalendarDays, 
    Plus, 
    Users, 
    CheckCircle2, 
    XCircle, 
    Search, 
    BookOpen, 
    Clock, 
    DollarSign, 
    X, 
    Save,
    Video,
    CreditCard,
    Package,
    SlidersHorizontal,
    Trash2,
    MoreHorizontal,
} from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface Schedule {
    id: number;
    course_id: number;
    course_title: string;
    course_image: string | null;
    course_category_name?: string | null;
    is_guides_category?: boolean;
    guia_info?: GuiaInfo | null;
    internal_id: string | null;
    instructor_name: string;
    start_date: string | null;
    end_date: string | null;
    price: number;
    students_count: number;
    zoom_classes_count?: number;
    is_active: boolean;
    is_expired?: boolean;
    msi_enabled?: boolean;
    msi_months?: number[];
    msi_allow_with_coupons?: boolean;
    modality?: 'synchronous' | 'asynchronous';
    is_in_review?: boolean;
    cohort_in_review?: boolean;
    course_in_review?: boolean;
    is_asynchronous?: boolean;
    has_zoom_advisories?: boolean;
    includes_physical_material?: boolean;
    default_package_preset_id?: number | null;
    allowed_delivery_modes?: 'both' | 'home_only' | 'classroom_only';
    shipping_payment_mode?: 'included' | 'student_pays' | 'capped';
    shipping_max_covered_amount?: number | null;
    physical_material_notes?: string | null;
    delivery_rounds?: DeliveryRound[];
}

interface DeliveryRound {
    [key: string]: string | number | undefined;
    id?: number;
    title: string;
    confirmation_deadline: string;
    planned_shipping_date: string;
    planned_classroom_date: string;
    classroom_time_window: string;
    classroom_location: string;
}

interface CourseDefaultSetting {
    default_modality?: 'synchronous' | 'asynchronous';
    default_includes_physical_material?: boolean;
    default_package_preset_id?: number | null;
    allowed_delivery_modes?: 'both' | 'home_only' | 'classroom_only';
    default_shipping_payment_mode?: 'included' | 'student_pays' | 'capped';
    default_shipping_max_covered_amount?: number | null;
    default_physical_material_notes?: string | null;
}

const MSI_MONTH_OPTIONS = [
    { months: 3, minAmount: 300 },
    { months: 6, minAmount: 600 },
    { months: 9, minAmount: 900 },
    { months: 12, minAmount: 1200 },
] as const;

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface SchedulesIndexProps {
    schedules: {
        data: Schedule[];
        links: PaginationLink[];
        total: number;
        current_page?: number;
        last_page?: number;
    };
    courses: Array<{
        id: number;
        title: string;
        category_name?: string | null;
        is_guides_category?: boolean;
    }>;
    instructors: Array<{ id: number; name: string }>;
    selectedCourseId: number | null;
    globalMsiEnabled?: boolean;
    packagePresets?: Array<{ id: number; name: string }>;
    courseDefaults?: Record<number, CourseDefaultSetting>;
    filters?: {
        search?: string;
        curso_id?: number | null;
        status?: 'vigentes' | 'expired' | 'all' | 'active' | 'inactive';
        instructor_id?: number | null;
        modality?: string;
    };
}

// === Componente Principal ===

export default function SchedulesIndex({
    schedules,
    courses = [],
    instructors = [],
    selectedCourseId = null,
    globalMsiEnabled = true,
    packagePresets = [],
    courseDefaults = {},
    filters = {},
}: SchedulesIndexProps) {
    const [searchText, setSearchText] = useState(filters.search ?? '');
    const [courseFilter, setCourseFilter] = useState<string>(
        filters.curso_id ? String(filters.curso_id) : selectedCourseId ? String(selectedCourseId) : '',
    );
    const [statusFilter, setStatusFilter] = useState<string>(filters.status ?? 'vigentes');
    const [instructorFilter, setInstructorFilter] = useState<string>(
        filters.instructor_id ? String(filters.instructor_id) : '',
    );
    const [modalityFilter, setModalityFilter] = useState<string>(filters.modality ?? '');

    const initialCourseId = Number(selectedCourseId || (courses[0]?.id ?? 0));
    const initialDefaults = initialCourseId ? courseDefaults[initialCourseId] : undefined;

    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [createForm, setCreateForm] = useState({
        course_id: selectedCourseId || (courses[0]?.id ?? ''),
        instructor_id: instructors[0]?.id ?? '',
        start_date: '',
        end_date: '',
        price: 0,
        internal_id: '',
        is_active: true,
        msi_enabled: false,
        msi_months: [3, 6] as number[],
        msi_allow_with_coupons: true,
        modality: (initialDefaults?.default_modality ?? 'synchronous') as 'synchronous' | 'asynchronous',
        includes_physical_material: Boolean(initialDefaults?.default_includes_physical_material ?? false),
        default_package_preset_id: (initialDefaults?.default_package_preset_id ?? '') as string | number,
        allowed_delivery_modes: (initialDefaults?.allowed_delivery_modes ?? 'both') as 'both' | 'home_only' | 'classroom_only',
        shipping_payment_mode: (initialDefaults?.default_shipping_payment_mode ?? 'included') as 'included' | 'student_pays' | 'capped',
        shipping_max_covered_amount:
            initialDefaults?.default_shipping_max_covered_amount != null
                ? String(initialDefaults.default_shipping_max_covered_amount)
                : '',
        physical_material_notes: initialDefaults?.default_physical_material_notes ?? '',
    });
    const [createGuiaFile, setCreateGuiaFile] = useState<File | null>(null);
    const [createSaving, setCreateSaving] = useState(false);
    const [createUploadProgress, setCreateUploadProgress] = useState<GuiaUploadProgress | null>(null);
    const [createError, setCreateError] = useState<string | null>(null);

    const [editingSettingsItemId, setEditingSettingsItemId] = useState<number | null>(null);
    const editingSettingsItem =
        editingSettingsItemId !== null
            ? (schedules.data.find((s) => s.id === editingSettingsItemId) ?? null)
            : null;
    const [settingsForm, setSettingsForm] = useState({
        modality: 'synchronous' as 'synchronous' | 'asynchronous',
        includes_physical_material: false,
        default_package_preset_id: '' as string | number,
        allowed_delivery_modes: 'both' as 'both' | 'home_only' | 'classroom_only',
        shipping_payment_mode: 'included' as 'included' | 'student_pays' | 'capped',
        shipping_max_covered_amount: '',
        physical_material_notes: '',
        delivery_rounds: [] as DeliveryRound[],
    });
    const [savingSettings, setSavingSettings] = useState(false);
    const [settingsGuiaFile, setSettingsGuiaFile] = useState<File | null>(null);
    const [settingsUploadProgress, setSettingsUploadProgress] = useState<GuiaUploadProgress | null>(null);
    const [settingsError, setSettingsError] = useState<string | null>(null);
    const selectedCreateCourse = courses.find((c) => Number(c.id) === Number(createForm.course_id));
    const isCreateGuidesCategory = Boolean(selectedCreateCourse?.is_guides_category);
    const [editingMsiItem, setEditingMsiItem] = useState<Schedule | null>(null);
    const [msiForm, setMsiForm] = useState({
        msi_enabled: false,
        msi_months: [3, 6] as number[],
        msi_allow_with_coupons: true,
    });
    const [savingMsi, setSavingMsi] = useState(false);

    // === Modales de MSI y Configuración Logística ===

    const openMsiModal = (item: Schedule) => {
        setEditingMsiItem(item);
        setMsiForm({
            msi_enabled: Boolean(item.msi_enabled),
            msi_months: item.msi_months && item.msi_months.length > 0 ? item.msi_months : [3, 6],
            msi_allow_with_coupons: item.msi_allow_with_coupons ?? true,
        });
    };

    const handleMsiSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingMsiItem) return;
        setSavingMsi(true);
        router.patch(
            `/admin/schedules/${editingMsiItem.id}/msi`,
            {
                msi_enabled: msiForm.msi_enabled,
                msi_months: msiForm.msi_enabled ? msiForm.msi_months : [],
                msi_allow_with_coupons: msiForm.msi_allow_with_coupons,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditingMsiItem(null),
                onFinish: () => setSavingMsi(false),
            },
        );
    };

    const openSettingsModal = (item: Schedule) => {
        setEditingSettingsItemId(item.id);
        setSettingsGuiaFile(null);
        setSettingsUploadProgress(null);
        setSettingsError(null);
        setSettingsForm({
            modality: item.is_asynchronous ? 'asynchronous' : 'synchronous',
            includes_physical_material: Boolean(item.includes_physical_material),
            default_package_preset_id: item.default_package_preset_id ?? '',
            allowed_delivery_modes: item.allowed_delivery_modes || 'both',
            shipping_payment_mode: item.shipping_payment_mode || 'included',
            shipping_max_covered_amount:
                item.shipping_max_covered_amount !== null && item.shipping_max_covered_amount !== undefined
                    ? String(item.shipping_max_covered_amount)
                    : '',
            physical_material_notes: item.physical_material_notes || '',
            delivery_rounds: (item.delivery_rounds || []).map((r) => ({
                id: r.id,
                title: r.title || '',
                confirmation_deadline: r.confirmation_deadline ? r.confirmation_deadline.slice(0, 10) : '',
                planned_shipping_date: r.planned_shipping_date ? r.planned_shipping_date.slice(0, 10) : '',
                planned_classroom_date: r.planned_classroom_date ? r.planned_classroom_date.slice(0, 10) : '',
                classroom_time_window: r.classroom_time_window || '',
                classroom_location: r.classroom_location || '',
            })),
        });
    };

    const handleSettingsSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingSettingsItem) return;
        setSavingSettings(true);
        setSettingsError(null);
        setSettingsUploadProgress(null);

        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('modality', settingsForm.modality);
        formData.append('includes_physical_material', settingsForm.includes_physical_material ? '1' : '0');
        if (settingsForm.includes_physical_material && settingsForm.default_package_preset_id !== '') {
            formData.append('default_package_preset_id', String(settingsForm.default_package_preset_id));
        }
        formData.append('allowed_delivery_modes', settingsForm.allowed_delivery_modes);
        formData.append('shipping_payment_mode', settingsForm.shipping_payment_mode);
        if (settingsForm.shipping_payment_mode === 'capped' && settingsForm.shipping_max_covered_amount !== '') {
            formData.append('shipping_max_covered_amount', settingsForm.shipping_max_covered_amount);
        }
        if (settingsForm.includes_physical_material && settingsForm.physical_material_notes.trim() !== '') {
            formData.append('physical_material_notes', settingsForm.physical_material_notes.trim());
        }
        if (settingsForm.includes_physical_material) {
            settingsForm.delivery_rounds.forEach((round, idx) => {
                Object.entries(round).forEach(([key, value]) => {
                    if (value !== undefined && value !== null && value !== '') {
                        formData.append(`delivery_rounds[${idx}][${key}]`, String(value));
                    }
                });
            });
        }
        if (settingsGuiaFile) {
            formData.append('guia_file', settingsGuiaFile);
        }

        const handleFailure = (message: string) => {
            setSettingsError(message);
            toast.error(message);
        };

        router.post(`/admin/schedules/${editingSettingsItem.id}/settings`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onProgress: (progress?: { percentage?: number; loaded?: number; total?: number }) => {
                if (!progress || !settingsGuiaFile) return;
                const loaded = Number(progress.loaded ?? 0);
                const total = Number(progress.total ?? settingsGuiaFile.size ?? 0);
                const percentage =
                    progress.percentage !== undefined
                        ? Math.round(progress.percentage)
                        : total > 0
                          ? Math.round((loaded / total) * 100)
                          : 0;
                setSettingsUploadProgress({ percentage, loaded, total });
            },
            onSuccess: () => {
                toast.success('Configuración actualizada correctamente.');
                setEditingSettingsItemId(null);
                setSettingsGuiaFile(null);
            },
            onError: (errs) => {
                const typedErrors = errs as Record<string, string>;
                const firstErr =
                    typedErrors.guia_file ||
                    Object.values(typedErrors)[0] ||
                    'No se pudo guardar la configuración.';
                handleFailure(firstErr);
            },
            onHttpException: (response) => {
                const status = response?.status;
                if (status === 413) {
                    handleFailure('El PDF supera el límite permitido por el servidor (413). No se guardaron los cambios.');
                } else {
                    handleFailure(`El servidor devolvió un error inesperado (${status || 'HTTP'}) al guardar. Intenta nuevamente.`);
                }
                return false;
            },
            onNetworkError: () => {
                handleFailure('Se perdió la conexión o se agotó el tiempo de espera al subir el archivo. Verifica tu red e intenta de nuevo.');
            },
            onFinish: () => {
                setSavingSettings(false);
                setSettingsUploadProgress(null);
            },
        });
    };

    // === Filtros y Acciones de Cohorte ===

    const applyFilters = (overrides?: {
        search?: string;
        curso_id?: string;
        status?: string;
        instructor_id?: string;
        modality?: string;
    }) => {
        const nextSearch = overrides?.search !== undefined ? overrides.search : searchText;
        const nextCourse = overrides?.curso_id !== undefined ? overrides.curso_id : courseFilter;
        const nextStatus = overrides?.status !== undefined ? overrides.status : statusFilter;
        const nextInstructor =
            overrides?.instructor_id !== undefined ? overrides.instructor_id : instructorFilter;
        const nextModality = overrides?.modality !== undefined ? overrides.modality : modalityFilter;

        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') params.search = nextSearch.trim();
        if (nextCourse !== '') params.curso_id = nextCourse;
        if (nextStatus !== '' && nextStatus !== 'vigentes') params.status = nextStatus;
        if (nextInstructor !== '') params.instructor_id = nextInstructor;
        if (nextModality !== '') params.modality = nextModality;

        router.get('/admin/registro/programacion', params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleResetFilters = () => {
        setSearchText('');
        setCourseFilter('');
        setStatusFilter('vigentes');
        setInstructorFilter('');
        setModalityFilter('');
        router.get('/admin/registro/programacion', {}, { preserveState: true });
    };

    const hasActiveFilters =
        searchText.trim() !== '' ||
        courseFilter !== '' ||
        (statusFilter !== '' && statusFilter !== 'vigentes') ||
        instructorFilter !== '' ||
        modalityFilter !== '';

    const handleToggleActive = (id: number) => {
        router.patch(`/admin/schedules/${id}/toggle`);
    };

    const handleToggleReview = (id: number) => {
        router.patch(`/admin/schedules/${id}/review`, {}, { preserveScroll: true });
    };

    const handleCreateSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setCreateSaving(true);
        setCreateError(null);
        setCreateUploadProgress(null);

        const formData = new FormData();
        formData.append('course_id', String(createForm.course_id));
        formData.append('instructor_id', String(createForm.instructor_id));
        formData.append('start_date', createForm.start_date);
        formData.append('end_date', createForm.end_date);
        formData.append('price', String(createForm.price));
        formData.append('internal_id', createForm.internal_id);
        formData.append('is_active', createForm.is_active ? '1' : '0');
        formData.append('msi_enabled', createForm.msi_enabled ? '1' : '0');
        formData.append('msi_allow_with_coupons', createForm.msi_allow_with_coupons ? '1' : '0');
        if (createForm.msi_enabled) {
            createForm.msi_months.forEach((m) => formData.append('msi_months[]', String(m)));
        }
        formData.append('modality', createForm.modality);
        formData.append('includes_physical_material', createForm.includes_physical_material ? '1' : '0');
        if (createForm.default_package_preset_id !== '') {
            formData.append('default_package_preset_id', String(createForm.default_package_preset_id));
        }
        formData.append('allowed_delivery_modes', createForm.allowed_delivery_modes);
        formData.append('shipping_payment_mode', createForm.shipping_payment_mode);
        if (createForm.shipping_max_covered_amount !== '') {
            formData.append('shipping_max_covered_amount', createForm.shipping_max_covered_amount);
        }
        if (createForm.physical_material_notes !== '') {
            formData.append('physical_material_notes', createForm.physical_material_notes);
        }
        if (isCreateGuidesCategory && createGuiaFile) {
            formData.append('guia_file', createGuiaFile);
        }

        const handleFailure = (message: string) => {
            setCreateError(message);
            toast.error(message);
        };

        router.post(`/admin/courses/${createForm.course_id}/schedules`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onProgress: (progress?: { percentage?: number; loaded?: number; total?: number }) => {
                if (!progress || !createGuiaFile) return;
                const loaded = Number(progress.loaded ?? 0);
                const total = Number(progress.total ?? createGuiaFile.size ?? 0);
                const percentage =
                    progress.percentage !== undefined
                        ? Math.round(progress.percentage)
                        : total > 0
                          ? Math.round((loaded / total) * 100)
                          : 0;
                setCreateUploadProgress({ percentage, loaded, total });
            },
            onSuccess: () => {
                toast.success('Programación creada correctamente.');
                setIsCreateOpen(false);
                setCreateGuiaFile(null);
            },
            onError: (errs) => {
                const typedErrors = errs as Record<string, string>;
                const firstErr =
                    typedErrors.guia_file ||
                    Object.values(typedErrors)[0] ||
                    'No se pudo crear la programación.';
                handleFailure(firstErr);
            },
            onHttpException: (response) => {
                const status = response?.status;
                if (status === 413) {
                    handleFailure('El PDF supera el límite permitido por el servidor (413). No se guardó la programación.');
                } else {
                    handleFailure(`El servidor devolvió un error inesperado (${status || 'HTTP'}) al guardar. Intenta nuevamente.`);
                }
                return false;
            },
            onNetworkError: () => {
                handleFailure('Se perdió la conexión o se agotó el tiempo de espera durante la subida. La cohorte NO se creó.');
            },
            onFinish: () => {
                setCreateSaving(false);
                setCreateUploadProgress(null);
            },
        });
    };

    // === Renderizado Principal y Modales ===

    return (
        <>
            <Head title="Programación de Cursos" />

            <div className="w-full space-y-5 p-4 sm:p-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#101E33] dark:text-neutral-100 flex items-center gap-2">
                            <CalendarDays className="w-6 h-6 text-blue-600 shrink-0" /> Programación de Cursos
                        </h1>
                        <p className="text-xs sm:text-sm text-neutral-500 mt-0.5">
                            Gestión de cohortes y calendarios de venta ({schedules.total} registros).
                        </p>
                    </div>

                    <Button
                        size="sm"
                        onClick={() => setIsCreateOpen(true)}
                        className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white px-4 text-xs sm:text-sm font-semibold gap-2 shadow-xs self-start sm:self-auto"
                    >
                        <Plus className="w-4 h-4" /> Programar Cohorte
                    </Button>
                </div>

                {/* Barra de Filtros Completa */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilters();
                    }}
                    className="grid grid-cols-1 gap-2.5 rounded-xl border border-neutral-200/80 bg-white p-3 shadow-xs sm:grid-cols-2 lg:grid-cols-12 dark:border-neutral-800 dark:bg-neutral-900"
                >
                    <div className="relative flex items-center lg:col-span-4">
                        <Search className="pointer-events-none absolute left-3 h-4 w-4 text-neutral-400" />
                        <Input
                            type="text"
                            placeholder="Buscar por curso, generación (ej. diciembre), instructor o #ID..."
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                            className="h-9 pl-9 pr-8 text-xs"
                        />
                        {searchText !== '' && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSearchText('');
                                    applyFilters({ search: '' });
                                }}
                                className="absolute right-2.5 text-neutral-400 hover:text-neutral-600"
                                title="Limpiar búsqueda"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>

                    <div className="flex items-center gap-2 lg:col-span-3">
                        <BookOpen className="h-4 w-4 shrink-0 text-neutral-400" />
                        <select
                            className="h-9 w-full rounded-lg border border-neutral-200 bg-transparent px-2.5 text-xs dark:border-neutral-700"
                            value={courseFilter}
                            onChange={(e) => {
                                setCourseFilter(e.target.value);
                                applyFilters({ curso_id: e.target.value });
                            }}
                        >
                            <option value="">Todos los cursos</option>
                            {courses.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.title}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="lg:col-span-2">
                        <select
                            className="h-9 w-full rounded-lg border border-neutral-200 bg-transparent px-2.5 text-xs dark:border-neutral-700"
                            value={statusFilter}
                            onChange={(e) => {
                                setStatusFilter(e.target.value);
                                applyFilters({ status: e.target.value });
                            }}
                        >
                            <option value="vigentes">Solo vigentes (Por fecha)</option>
                            <option value="review">En revisión (Solo inscritos)</option>
                            <option value="expired">Finalizados / Vencidos</option>
                            <option value="inactive">Desactivados</option>
                            <option value="all">Todos (Incluye históricos)</option>
                        </select>
                    </div>

                    <div className="lg:col-span-2">
                        <select
                            className="h-9 w-full rounded-lg border border-neutral-200 bg-transparent px-2.5 text-xs dark:border-neutral-700"
                            value={modalityFilter}
                            onChange={(e) => {
                                setModalityFilter(e.target.value);
                                applyFilters({ modality: e.target.value });
                            }}
                        >
                            <option value="">Todas las modalidades</option>
                            <option value="synchronous">Sincrónico (Zoom)</option>
                            <option value="asynchronous">Asincrónico (Sin Zoom)</option>
                            <option value="physical_material">Con material físico</option>
                        </select>
                    </div>

                    <div className="flex items-center gap-1.5 lg:col-span-1 lg:justify-end">
                        <Button type="submit" size="sm" variant="secondary" className="h-9 flex-1 text-xs lg:flex-initial">
                            Filtrar
                        </Button>
                        {hasActiveFilters && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={handleResetFilters}
                                className="h-9 px-2 text-xs text-neutral-500 hover:text-neutral-800"
                                title="Limpiar todos los filtros"
                            >
                                <X className="h-4 w-4" />
                            </Button>
                        )}
                    </div>
                </form>

                {/* Mobile Cards */}
                <div className="space-y-3 md:hidden">
                    {schedules.data.length === 0 ? (
                        <div className="rounded-xl border border-neutral-200/80 bg-white p-8 text-center text-xs text-neutral-500 dark:border-neutral-800 dark:bg-neutral-900">
                            No hay programaciones registradas para los criterios seleccionados.
                        </div>
                    ) : (
                        schedules.data.map((item) => (
                            <div
                                key={item.id}
                                className="rounded-xl border border-neutral-200/80 bg-white p-4 shadow-xs space-y-3 dark:border-neutral-800 dark:bg-neutral-900"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span className="font-mono text-[11px] text-neutral-400">#{item.id}</span>
                                            <Badge variant="outline" className="font-mono text-[11px]">
                                                {item.internal_id || 'Sin ID'}
                                            </Badge>
                                        </div>
                                        <h3 className="font-semibold text-sm text-[#101E33] dark:text-neutral-100">
                                            {item.course_title}
                                        </h3>
                                        <GuiaStatusBadge
                                            guiaInfo={item.guia_info}
                                            isGuidesCategory={item.is_guides_category}
                                        />
                                    </div>
                                    <Badge
                                        variant={!item.is_active ? 'destructive' : item.is_expired ? 'secondary' : 'outline'}
                                        className={!item.is_active ? 'text-[11px]' : item.is_expired ? 'text-[11px] text-neutral-500' : 'border-emerald-300 text-emerald-700 text-[11px]'}
                                    >
                                        {!item.is_active ? 'Inactivo' : item.is_expired ? 'Finalizado' : 'Vigente'}
                                    </Badge>
                                </div>

                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-neutral-500">
                                    <span>Instructor: {item.instructor_name}</span>
                                    <span>
                                        {item.start_date && item.end_date ? `${item.start_date} - ${item.end_date}` : 'Sin fechas'}
                                    </span>
                                    <Badge className="bg-blue-50 text-blue-700 border border-blue-200 text-[11px]">
                                        {item.students_count} alumnos
                                    </Badge>
                                </div>

                                <div className="flex flex-wrap gap-1.5 pt-2 border-t border-neutral-100 dark:border-neutral-800">
                                    <Button asChild size="sm" variant="outline" className="h-8 rounded-lg px-2.5 text-xs text-amber-600 border-amber-200">
                                        <Link href={`/admin/registro/contenido?cp_id=${item.id}`}>
                                            <BookOpen className="w-3.5 h-3.5 mr-1" /> Contenido
                                        </Link>
                                    </Button>
                                    {!item.is_asynchronous && (
                                        <Button asChild size="sm" variant="outline" className="h-8 rounded-lg px-2.5 text-xs text-indigo-600 border-indigo-200">
                                            <Link href={`/admin/schedules/${item.id}/zoom-classes`}>
                                                <Video className="w-3.5 h-3.5 mr-1" /> Zoom
                                                {item.zoom_classes_count && item.zoom_classes_count > 0 ? ` (${item.zoom_classes_count})` : ''}
                                            </Link>
                                        </Button>
                                    )}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="h-8 rounded-lg px-2.5 text-xs text-teal-700 border-teal-200"
                                        onClick={() => openSettingsModal(item)}
                                    >
                                        <SlidersHorizontal className="w-3.5 h-3.5 mr-1" />{' '}
                                        {item.is_guides_category || item.guia_info ? 'Modalidad / Guía' : 'Modalidad'}
                                    </Button>
                                    <Button asChild size="sm" variant="outline" className="h-8 rounded-lg px-2.5 text-xs text-blue-600 border-blue-200">
                                        <Link href={`/admin/curso/${item.id}`}>
                                            <Users className="w-3.5 h-3.5 mr-1" /> Alumnos
                                        </Link>
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="h-8 rounded-lg px-2.5 text-xs text-purple-600 border-purple-200"
                                        onClick={() => openMsiModal(item)}
                                    >
                                        <CreditCard className="w-3.5 h-3.5 mr-1" /> MSI
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className={`h-8 rounded-lg px-2.5 text-xs ${item.is_active ? 'text-neutral-600' : 'text-emerald-600 border-emerald-200'}`}
                                        onClick={() => handleToggleActive(item.id)}
                                    >
                                        {item.is_active ? 'Desactivar' : 'Activar'}
                                    </Button>
                                </div>
                            </div>
                        ))
                    )}
                </div>

                {/* Desktop & Laptop Compact Table (5 columns - Zero Horizontal Overflow) */}
                <Card className="hidden md:block rounded-xl border-neutral-200/80 dark:border-neutral-800 shadow-xs overflow-hidden">
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-neutral-50/70 dark:bg-neutral-900/50">
                                    <TableHead className="min-w-[260px]">Curso y Generación</TableHead>
                                    <TableHead className="w-[120px] whitespace-nowrap">Vigencia</TableHead>
                                    <TableHead className="w-[90px] text-center whitespace-nowrap">Alumnos</TableHead>
                                    <TableHead className="w-[100px] text-center whitespace-nowrap">Estatus</TableHead>
                                    <TableHead className="w-[165px] text-right whitespace-nowrap">Acciones</TableHead>
                                </TableRow>
                            </TableHeader>
                        <TableBody>
                            {schedules.data.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={5} className="text-center py-12 text-neutral-400 text-sm">
                                        No hay programaciones registradas para los criterios seleccionados.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                schedules.data.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="min-w-[260px] max-w-[380px]">
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex items-center gap-1.5 min-w-0">
                                                    <span className="font-mono text-[11px] text-neutral-400 shrink-0">#{item.id}</span>
                                                    <span className="font-semibold text-sm text-[#101E33] dark:text-neutral-100 truncate" title={item.course_title}>
                                                        {item.course_title}
                                                    </span>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-1.5 text-xs text-neutral-500">
                                                    <Badge variant="outline" className="font-mono text-[11px] font-medium max-w-[220px] justify-start" title={item.internal_id || 'Sin ID'}>
                                                        <span className="truncate">{item.internal_id || 'Sin ID'}</span>
                                                    </Badge>
                                                    <span className="truncate max-w-[160px]" title={item.instructor_name}>
                                                        · {item.instructor_name}
                                                    </span>
                                                    {item.msi_enabled && item.msi_months && item.msi_months.length > 0 && (
                                                        <Badge className="bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px]">
                                                            MSI {item.msi_months.join('/')}
                                                        </Badge>
                                                    )}
                                                    {item.is_asynchronous ? (
                                                        <Badge className="bg-amber-50 text-amber-800 border border-amber-200 text-[10px]">
                                                            Asincrónico
                                                        </Badge>
                                                    ) : (
                                                        <Badge className="bg-sky-50 text-sky-700 border border-sky-200 text-[10px]">
                                                            Zoom en vivo
                                                        </Badge>
                                                    )}
                                                    {item.is_in_review && (
                                                        <Badge className="bg-amber-50 text-amber-800 border border-amber-300 text-[10px]">
                                                            En revisión (Solo inscritos)
                                                        </Badge>
                                                    )}
                                                    {item.includes_physical_material && (
                                                        <Badge className="bg-teal-50 text-teal-700 border border-teal-200 text-[10px] gap-1">
                                                            <Package className="h-2.5 w-2.5" /> Material físico
                                                        </Badge>
                                                    )}
                                                    <GuiaStatusBadge
                                                        guiaInfo={item.guia_info}
                                                        isGuidesCategory={item.is_guides_category}
                                                    />
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-xs text-neutral-600 dark:text-neutral-400 whitespace-nowrap">
                                            {item.start_date && item.end_date ? (
                                                <div className="leading-tight space-y-0.5">
                                                    <div>{item.start_date}</div>
                                                    <div className="text-neutral-400">{item.end_date}</div>
                                                </div>
                                            ) : (
                                                <span className="italic text-neutral-400">Sin fechas</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-center whitespace-nowrap">
                                            <Badge className="bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold">
                                                {item.students_count}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-center whitespace-nowrap">
                                            <Badge
                                                variant={!item.is_active ? 'destructive' : item.is_in_review ? 'outline' : item.is_expired ? 'secondary' : 'outline'}
                                                className={!item.is_active ? 'text-[11px]' : item.is_in_review ? 'border-amber-300 bg-amber-50 text-amber-800 text-[11px]' : item.is_expired ? 'text-[11px] text-neutral-500' : 'border-emerald-300 text-emerald-700 text-[11px]'}
                                            >
                                                {!item.is_active ? 'Inactivo' : item.is_in_review ? 'En revisión' : item.is_expired ? 'Finalizado' : 'Vigente'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right whitespace-nowrap">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 px-2.5 text-xs rounded-lg text-blue-600 hover:text-blue-700 hover:bg-blue-50 border-blue-200"
                                                    title="Ver alumnos inscritos"
                                                >
                                                    <Link href={`/admin/curso/${item.id}`}>
                                                        <Users className="w-3.5 h-3.5 mr-1" />
                                                        Alumnos
                                                    </Link>
                                                </Button>

                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-8 w-8 p-0 rounded-lg"
                                                            title="Más acciones"
                                                        >
                                                            <MoreHorizontal className="w-4 h-4" />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-52">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={`/admin/registro/contenido?cp_id=${item.id}`}>
                                                                <BookOpen className="w-4 h-4 mr-2 text-amber-600" />
                                                                Programar contenido
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        {!item.is_asynchronous ? (
                                                            <DropdownMenuItem asChild>
                                                                <Link href={`/admin/schedules/${item.id}/zoom-classes`}>
                                                                    <Video className="w-4 h-4 mr-2 text-indigo-600" />
                                                                    Clases Zoom
                                                                    {item.zoom_classes_count && item.zoom_classes_count > 0
                                                                        ? ` (${item.zoom_classes_count})`
                                                                        : ''}
                                                                </Link>
                                                            </DropdownMenuItem>
                                                        ) : (
                                                            <DropdownMenuItem disabled>
                                                                <Video className="w-4 h-4 mr-2 opacity-50" />
                                                                Asincrónico (sin Zoom)
                                                            </DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuItem onClick={() => openSettingsModal(item)}>
                                                            <SlidersHorizontal className="w-4 h-4 mr-2 text-teal-600" />
                                                            {item.is_guides_category || item.guia_info
                                                                ? 'Modalidad, material y guía'
                                                                : 'Modalidad y material'}
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem onClick={() => openMsiModal(item)}>
                                                            <CreditCard className="w-4 h-4 mr-2 text-purple-600" />
                                                            Configurar MSI
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem onClick={() => handleToggleReview(item.id)}>
                                                            <SlidersHorizontal className="w-4 h-4 mr-2 text-amber-600" />
                                                            {item.cohort_in_review ? 'Quitar modo revisión' : 'Poner en revisión'}
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            onClick={() => handleToggleActive(item.id)}
                                                            className={
                                                                item.is_active
                                                                    ? 'text-red-600 focus:text-red-600'
                                                                    : 'text-emerald-600 focus:text-emerald-600'
                                                            }
                                                        >
                                                            {item.is_active ? (
                                                                <>
                                                                    <XCircle className="w-4 h-4 mr-2" />
                                                                    Desactivar cohorte
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <CheckCircle2 className="w-4 h-4 mr-2" />
                                                                    Activar cohorte
                                                                </>
                                                            )}
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                    </div>
                </Card>

                {/* Paginación */}
                {schedules.links && schedules.links.length > 3 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                        <p className="text-xs text-neutral-500">
                            Total: <strong>{schedules.total}</strong> cohortes
                        </p>
                        <div className="flex flex-wrap items-center gap-1">
                            {schedules.links.map((link, idx) => {
                                const cleanLabel = link.label
                                    .replace(/&laquo;/g, '«')
                                    .replace(/&raquo;/g, '»')
                                    .replace(/Previous/i, 'Anterior')
                                    .replace(/Next/i, 'Siguiente');

                                if (!link.url) {
                                    return (
                                        <span
                                            key={idx}
                                            className="rounded-lg border border-neutral-200 px-2.5 py-1 text-xs text-neutral-400 dark:border-neutral-800"
                                        >
                                            {cleanLabel}
                                        </span>
                                    );
                                }

                                return (
                                    <Link
                                        key={idx}
                                        href={link.url}
                                        preserveState
                                        preserveScroll
                                        className={`rounded-lg border px-2.5 py-1 text-xs transition-colors ${
                                            link.active
                                                ? 'border-blue-600 bg-blue-600 font-semibold text-white'
                                                : 'border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50 dark:border-neutral-800 dark:bg-neutral-900 dark:text-neutral-300'
                                        }`}
                                    >
                                        {cleanLabel}
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Create Modal */}
                {isCreateOpen && (
                    <div className="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
                        <div className="bg-white dark:bg-neutral-900 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 shadow-2xl border border-neutral-200 dark:border-neutral-800">
                            <div className="flex items-center justify-between">
                                <h3 className="text-lg font-bold">Programar Nueva Cohorte</h3>
                                <button onClick={() => setIsCreateOpen(false)} className="text-neutral-400 hover:text-neutral-600">
                                    <X className="w-5 h-5" />
                                </button>
                            </div>

                            <form onSubmit={handleCreateSubmit} className="space-y-4">
                                <div className="space-y-1">
                                    <Label className="text-xs">Curso Base</Label>
                                    <select
                                        required
                                        className="w-full text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-transparent p-2"
                                        value={createForm.course_id}
                                        onChange={(e) => {
                                            const cid = Number(e.target.value);
                                            const defaults = courseDefaults[cid];
                                            const nextCourse = courses.find((c) => Number(c.id) === cid);
                                            if (!nextCourse?.is_guides_category) {
                                                setCreateGuiaFile(null);
                                            }
                                            setCreateError(null);
                                            setCreateForm({
                                                ...createForm,
                                                course_id: cid,
                                                modality: defaults?.default_modality ?? 'synchronous',
                                                includes_physical_material: Boolean(
                                                    defaults?.default_includes_physical_material ?? false,
                                                ),
                                                default_package_preset_id: defaults?.default_package_preset_id ?? '',
                                                allowed_delivery_modes: defaults?.allowed_delivery_modes ?? 'both',
                                                shipping_payment_mode:
                                                    defaults?.default_shipping_payment_mode ?? 'included',
                                                shipping_max_covered_amount:
                                                    defaults?.default_shipping_max_covered_amount != null
                                                        ? String(defaults.default_shipping_max_covered_amount)
                                                        : '',
                                                physical_material_notes:
                                                    defaults?.default_physical_material_notes ?? '',
                                            });
                                        }}
                                    >
                                        {courses.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.title}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label className="text-xs">Identificador / Generación</Label>
                                        <Input
                                            placeholder="Ej: GEN-2026-A"
                                            value={createForm.internal_id}
                                            onChange={(e) => setCreateForm({ ...createForm, internal_id: e.target.value })}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Instructor</Label>
                                        <select
                                            required
                                            className="w-full text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-transparent p-2"
                                            value={createForm.instructor_id}
                                            onChange={(e) => setCreateForm({ ...createForm, instructor_id: Number(e.target.value) })}
                                        >
                                            {instructors.map((i) => (
                                                <option key={i.id} value={i.id}>
                                                    {i.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label className="text-xs">Fecha Inicio</Label>
                                        <Input
                                            type="date"
                                            required
                                            value={createForm.start_date}
                                            onChange={(e) => setCreateForm({ ...createForm, start_date: e.target.value })}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Fecha Fin</Label>
                                        <Input
                                            type="date"
                                            required
                                            value={createForm.end_date}
                                            onChange={(e) => setCreateForm({ ...createForm, end_date: e.target.value })}
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1">
                                    <Label className="text-xs">Precio de Venta ($ MXN)</Label>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        value={createForm.price}
                                        onChange={(e) => setCreateForm({ ...createForm, price: parseFloat(e.target.value) || 0 })}
                                    />
                                </div>

                                {isCreateGuidesCategory && (
                                    <GuiaFileField
                                        selectedFile={createGuiaFile}
                                        onSelectFile={(file) => {
                                            setCreateGuiaFile(file);
                                            setCreateError(null);
                                        }}
                                        uploadProgress={createUploadProgress}
                                        isUploading={createSaving}
                                        error={createError}
                                        inputId="schedules_create_guia_file"
                                        compact
                                    />
                                )}

                                <div className="space-y-3 rounded-xl border border-teal-100 bg-teal-50/40 p-3.5">
                                    <div className="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setCreateForm({ ...createForm, modality: 'synchronous' })}
                                            className={`rounded-lg border px-2.5 py-2 text-xs font-semibold ${
                                                createForm.modality === 'synchronous'
                                                    ? 'border-sky-600 bg-sky-600 text-white'
                                                    : 'border-neutral-200 bg-white text-neutral-700'
                                            }`}
                                        >
                                            Sincrónico (Con Zoom)
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setCreateForm({ ...createForm, modality: 'asynchronous' })}
                                            className={`rounded-lg border px-2.5 py-2 text-xs font-semibold ${
                                                createForm.modality === 'asynchronous'
                                                    ? 'border-amber-600 bg-amber-600 text-white'
                                                    : 'border-neutral-200 bg-white text-neutral-700'
                                            }`}
                                        >
                                            Asincrónico (Sin Zoom)
                                        </button>
                                    </div>
                                    <label className="flex items-center justify-between text-xs font-medium text-neutral-700">
                                        <span>¿Incluye envío de material didáctico físico?</span>
                                        <input
                                            type="checkbox"
                                            checked={createForm.includes_physical_material}
                                            onChange={(e) =>
                                                setCreateForm({ ...createForm, includes_physical_material: e.target.checked })
                                            }
                                            className="h-4 w-4 rounded border-gray-300 text-teal-600"
                                        />
                                    </label>
                                </div>

                                <div className="space-y-3 rounded-xl border border-indigo-100 bg-indigo-50/40 p-3.5">
                                    <div className="flex items-center justify-between">
                                        <Label className="text-xs font-semibold text-[#101E33]">Habilitar Meses Sin Intereses (MSI)</Label>
                                        <input
                                            type="checkbox"
                                            checked={createForm.msi_enabled}
                                            onChange={(e) => setCreateForm({ ...createForm, msi_enabled: e.target.checked })}
                                            className="h-4 w-4 rounded border-gray-300 text-indigo-600"
                                        />
                                    </div>
                                    {createForm.msi_enabled && (
                                        <>
                                            <div className="grid grid-cols-2 gap-2">
                                                {MSI_MONTH_OPTIONS.map((opt) => {
                                                    const checked = createForm.msi_months.includes(opt.months);
                                                    return (
                                                        <button
                                                            key={opt.months}
                                                            type="button"
                                                            onClick={() =>
                                                                setCreateForm({
                                                                    ...createForm,
                                                                    msi_months: checked
                                                                        ? createForm.msi_months.filter((m) => m !== opt.months)
                                                                        : [...createForm.msi_months, opt.months].sort((a, b) => a - b),
                                                                })
                                                            }
                                                            className={`flex items-center justify-between rounded-lg border px-2.5 py-1.5 text-xs font-semibold ${
                                                                checked
                                                                    ? 'border-indigo-500 bg-indigo-600 text-white'
                                                                    : 'border-neutral-200 bg-white text-neutral-700'
                                                            }`}
                                                        >
                                                            <span>{opt.months} MSI</span>
                                                            <span className="text-[10px] opacity-80">mín. ${opt.minAmount}</span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                            <label className="flex items-center justify-between text-xs text-neutral-700">
                                                <span>¿Permitir MSI con cupones de descuento?</span>
                                                <input
                                                    type="checkbox"
                                                    checked={createForm.msi_allow_with_coupons}
                                                    onChange={(e) =>
                                                        setCreateForm({ ...createForm, msi_allow_with_coupons: e.target.checked })
                                                    }
                                                    className="h-4 w-4 rounded border-gray-300 text-indigo-600"
                                                />
                                            </label>
                                        </>
                                    )}
                                </div>

                                {createError && !isCreateGuidesCategory && (
                                    <div className="rounded-xl border border-red-300 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                                        {createError}
                                    </div>
                                )}

                                <div className="flex justify-end gap-2 pt-2">
                                    <Button type="button" variant="outline" size="sm" disabled={createSaving} onClick={() => setIsCreateOpen(false)}>
                                        Cancelar
                                    </Button>
                                    <Button type="submit" size="sm" disabled={createSaving} className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold">
                                        <Save className="w-4 h-4 mr-1.5" />{' '}
                                        {createSaving
                                            ? createUploadProgress && createGuiaFile
                                                ? `Subiendo ${createUploadProgress.percentage}%...`
                                                : 'Guardando...'
                                            : 'Guardar Programación'}
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}

                {/* Quick Edit Modalidad y Material Físico */}
                {editingSettingsItem && (
                    <div className="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
                        <div className="bg-white dark:bg-neutral-900 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 shadow-2xl border border-neutral-200 dark:border-neutral-800">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h3 className="text-base font-bold">
                                        {editingSettingsItem.is_guides_category || editingSettingsItem.guia_info
                                            ? 'Modalidad, Material y Guía PDF'
                                            : 'Modalidad y Material Físico'}
                                    </h3>
                                    <p className="text-xs text-neutral-500 truncate max-w-[280px]">
                                        {editingSettingsItem.course_title} · {editingSettingsItem.internal_id || `#${editingSettingsItem.id}`}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    disabled={savingSettings}
                                    onClick={() => setEditingSettingsItemId(null)}
                                    className="text-neutral-400 hover:text-neutral-600 disabled:opacity-40"
                                >
                                    <X className="w-5 h-5" />
                                </button>
                            </div>

                            <form onSubmit={handleSettingsSubmit} className="space-y-4">
                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Modalidad del curso</Label>
                                    <div className="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setSettingsForm({ ...settingsForm, modality: 'synchronous' })}
                                            className={`rounded-lg border px-3 py-2 text-xs font-semibold ${
                                                settingsForm.modality === 'synchronous'
                                                    ? 'border-sky-600 bg-sky-600 text-white'
                                                    : 'border-neutral-200 bg-white text-neutral-700'
                                            }`}
                                        >
                                            Sincrónico (Con Zoom)
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setSettingsForm({ ...settingsForm, modality: 'asynchronous' })}
                                            className={`rounded-lg border px-3 py-2 text-xs font-semibold ${
                                                settingsForm.modality === 'asynchronous'
                                                    ? 'border-amber-600 bg-amber-600 text-white'
                                                    : 'border-neutral-200 bg-white text-neutral-700'
                                            }`}
                                        >
                                            Asincrónico (Sin Zoom)
                                        </button>
                                    </div>
                                </div>

                                <label className="flex items-center justify-between rounded-xl border border-neutral-200 p-3 text-xs font-medium">
                                    <span>Incluye envío de material didáctico físico</span>
                                    <input
                                        type="checkbox"
                                        checked={settingsForm.includes_physical_material}
                                        onChange={(e) =>
                                            setSettingsForm({ ...settingsForm, includes_physical_material: e.target.checked })
                                        }
                                        className="h-4 w-4 rounded border-gray-300 text-teal-600"
                                    />
                                </label>

                                {settingsForm.includes_physical_material && (
                                    <div className="space-y-3 rounded-xl border border-teal-100 bg-teal-50/40 p-3.5">
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Kit / Paquete por defecto</Label>
                                                <select
                                                    className="h-9 w-full rounded-lg border border-neutral-200 bg-white px-2.5 text-xs"
                                                    value={settingsForm.default_package_preset_id}
                                                    onChange={(e) =>
                                                        setSettingsForm({
                                                            ...settingsForm,
                                                            default_package_preset_id: e.target.value ? Number(e.target.value) : '',
                                                        })
                                                    }
                                                >
                                                    <option value="">Sin kit predefinido</option>
                                                    {packagePresets.map((preset) => (
                                                        <option key={preset.id} value={preset.id}>
                                                            {preset.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>

                                            <div className="space-y-1">
                                                <Label className="text-xs">Modalidades permitidas</Label>
                                                <select
                                                    className="h-9 w-full rounded-lg border border-neutral-200 bg-white px-2.5 text-xs"
                                                    value={settingsForm.allowed_delivery_modes}
                                                    onChange={(e) =>
                                                        setSettingsForm({
                                                            ...settingsForm,
                                                            allowed_delivery_modes: e.target.value as 'both' | 'home_only' | 'classroom_only',
                                                        })
                                                    }
                                                >
                                                    <option value="both">Domicilio y Aula física</option>
                                                    <option value="home_only">Solo envío a domicilio</option>
                                                    <option value="classroom_only">Solo entrega en aula</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div className="space-y-1">
                                            <Label className="text-xs">Costo del envío</Label>
                                            <select
                                                className="h-9 w-full rounded-lg border border-neutral-200 bg-white px-2.5 text-xs"
                                                value={settingsForm.shipping_payment_mode}
                                                onChange={(e) =>
                                                    setSettingsForm({
                                                        ...settingsForm,
                                                        shipping_payment_mode: e.target.value as 'included' | 'student_pays' | 'capped',
                                                    })
                                                }
                                            >
                                                <option value="included">Incluido en el curso (cubre Sapius)</option>
                                                <option value="student_pays">El alumno cubre el envío</option>
                                                <option value="capped">Sapius cubre hasta un monto máximo</option>
                                            </select>
                                        </div>

                                        {settingsForm.shipping_payment_mode === 'capped' && (
                                            <div className="space-y-1">
                                                <Label className="text-xs">Monto máximo cubierto ($ MXN)</Label>
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    value={settingsForm.shipping_max_covered_amount}
                                                    onChange={(e) =>
                                                        setSettingsForm({
                                                            ...settingsForm,
                                                            shipping_max_covered_amount: e.target.value,
                                                        })
                                                    }
                                                    placeholder="Ej. 200.00"
                                                />
                                            </div>
                                        )}

                                        <div className="space-y-1">
                                            <Label className="text-xs">Descripción del material físico (opcional)</Label>
                                            <Input
                                                value={settingsForm.physical_material_notes}
                                                onChange={(e) =>
                                                    setSettingsForm({ ...settingsForm, physical_material_notes: e.target.value })
                                                }
                                                placeholder="Ej. Guía impresa + Kit de estudio SAPIUS"
                                            />
                                        </div>

                                        <div className="space-y-2 border-t border-teal-200/70 pt-3">
                                            <div className="flex items-center justify-between">
                                                <Label className="text-xs font-semibold">Rondas de Entrega Previstas</Label>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 text-xs gap-1"
                                                    onClick={() =>
                                                        setSettingsForm({
                                                            ...settingsForm,
                                                            delivery_rounds: [
                                                                ...settingsForm.delivery_rounds,
                                                                {
                                                                    title: `Ronda ${settingsForm.delivery_rounds.length + 1}`,
                                                                    confirmation_deadline: '',
                                                                    planned_shipping_date: '',
                                                                    planned_classroom_date: '',
                                                                    classroom_time_window: '',
                                                                    classroom_location: '',
                                                                },
                                                            ],
                                                        })
                                                    }
                                                >
                                                    <Plus className="h-3.5 w-3.5" /> Agregar ronda
                                                </Button>
                                            </div>

                                            {settingsForm.delivery_rounds.length === 0 ? (
                                                <p className="text-[11px] text-neutral-500">
                                                    No hay rondas configuradas. Agrega al menos una ronda para fechas de corte y entrega.
                                                </p>
                                            ) : (
                                                <div className="space-y-2.5">
                                                    {settingsForm.delivery_rounds.map((round, idx) => (
                                                        <div
                                                            key={round.id ?? idx}
                                                            className="rounded-lg border border-neutral-200 bg-white p-2.5 space-y-2"
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <Input
                                                                    value={round.title}
                                                                    onChange={(e) => {
                                                                        const next = [...settingsForm.delivery_rounds];
                                                                        next[idx] = { ...next[idx], title: e.target.value };
                                                                        setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                    }}
                                                                    placeholder="Título de la ronda"
                                                                    className="h-8 text-xs font-medium"
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    className="h-7 w-7 text-red-500 hover:text-red-600"
                                                                    onClick={() => {
                                                                        const next = settingsForm.delivery_rounds.filter((_, i) => i !== idx);
                                                                        setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                    }}
                                                                >
                                                                    <Trash2 className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </div>
                                                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                                                <div>
                                                                    <Label className="text-[10px] text-neutral-500">Fecha límite confirmación</Label>
                                                                    <Input
                                                                        type="date"
                                                                        value={round.confirmation_deadline}
                                                                        onChange={(e) => {
                                                                            const next = [...settingsForm.delivery_rounds];
                                                                            next[idx] = { ...next[idx], confirmation_deadline: e.target.value };
                                                                            setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                        }}
                                                                        className="h-8 text-xs"
                                                                    />
                                                                </div>
                                                                <div>
                                                                    <Label className="text-[10px] text-neutral-500">Envío a domicilio</Label>
                                                                    <Input
                                                                        type="date"
                                                                        value={round.planned_shipping_date}
                                                                        onChange={(e) => {
                                                                            const next = [...settingsForm.delivery_rounds];
                                                                            next[idx] = { ...next[idx], planned_shipping_date: e.target.value };
                                                                            setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                        }}
                                                                        className="h-8 text-xs"
                                                                    />
                                                                </div>
                                                                <div>
                                                                    <Label className="text-[10px] text-neutral-500">Entrega en aula</Label>
                                                                    <Input
                                                                        type="date"
                                                                        value={round.planned_classroom_date}
                                                                        onChange={(e) => {
                                                                            const next = [...settingsForm.delivery_rounds];
                                                                            next[idx] = { ...next[idx], planned_classroom_date: e.target.value };
                                                                            setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                        }}
                                                                        className="h-8 text-xs"
                                                                    />
                                                                </div>
                                                            </div>
                                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                                <Input
                                                                    value={round.classroom_time_window}
                                                                    onChange={(e) => {
                                                                        const next = [...settingsForm.delivery_rounds];
                                                                        next[idx] = { ...next[idx], classroom_time_window: e.target.value };
                                                                        setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                    }}
                                                                    placeholder="Horario aula (ej. 10:00 - 14:00)"
                                                                    className="h-8 text-xs"
                                                                />
                                                                <Input
                                                                    value={round.classroom_location}
                                                                    onChange={(e) => {
                                                                        const next = [...settingsForm.delivery_rounds];
                                                                        next[idx] = { ...next[idx], classroom_location: e.target.value };
                                                                        setSettingsForm({ ...settingsForm, delivery_rounds: next });
                                                                    }}
                                                                    placeholder="Lugar / Sede aula"
                                                                    className="h-8 text-xs"
                                                                />
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                )}

                                {(editingSettingsItem.is_guides_category || editingSettingsItem.guia_info) && (
                                    <GuiaFileField
                                        currentGuia={editingSettingsItem.guia_info}
                                        selectedFile={settingsGuiaFile}
                                        onSelectFile={(file) => {
                                            setSettingsGuiaFile(file);
                                            setSettingsError(null);
                                        }}
                                        uploadProgress={settingsUploadProgress}
                                        isUploading={savingSettings}
                                        error={settingsError}
                                        inputId="schedules_settings_guia_file"
                                        compact
                                    />
                                )}

                                {settingsError &&
                                    !editingSettingsItem.is_guides_category &&
                                    !editingSettingsItem.guia_info && (
                                        <div className="rounded-xl border border-red-300 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                                            {settingsError}
                                        </div>
                                    )}

                                <div className="flex justify-end gap-2 pt-2">
                                    <Button type="button" variant="outline" size="sm" disabled={savingSettings} onClick={() => setEditingSettingsItemId(null)}>
                                        Cancelar
                                    </Button>
                                    <Button type="submit" size="sm" disabled={savingSettings} className="bg-teal-600 hover:bg-teal-700 text-white">
                                        {savingSettings
                                            ? settingsUploadProgress && settingsGuiaFile
                                                ? `Subiendo ${settingsUploadProgress.percentage}%...`
                                                : 'Guardando...'
                                            : 'Guardar Configuración'}
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}

                {/* Quick Edit MSI Modal */}
                {editingMsiItem && (
                    <div className="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
                        <div className="bg-white dark:bg-neutral-900 rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl border border-neutral-200 dark:border-neutral-800">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h3 className="text-base font-bold">Meses Sin Intereses (MSI)</h3>
                                    <p className="text-xs text-neutral-500 truncate max-w-[280px]">
                                        {editingMsiItem.course_title} · {editingMsiItem.internal_id || `#${editingMsiItem.id}`}
                                    </p>
                                </div>
                                <button onClick={() => setEditingMsiItem(null)} className="text-neutral-400 hover:text-neutral-600">
                                    <X className="w-5 h-5" />
                                </button>
                            </div>

                            {!globalMsiEnabled && (
                                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                                    Aviso: El interruptor global <code className="font-mono">OPENPAY_MSI_ENABLED</code> está apagado en <code className="font-mono">.env</code>.
                                </div>
                            )}

                            <form onSubmit={handleMsiSubmit} className="space-y-4">
                                <label className="flex items-center justify-between rounded-xl border border-neutral-200 p-3 text-sm font-medium">
                                    <span>Habilitar MSI en esta cohorte</span>
                                    <input
                                        type="checkbox"
                                        checked={msiForm.msi_enabled}
                                        onChange={(e) => setMsiForm({ ...msiForm, msi_enabled: e.target.checked })}
                                        className="h-4 w-4 rounded border-gray-300 text-indigo-600"
                                    />
                                </label>

                                {msiForm.msi_enabled && (
                                    <>
                                        <div className="space-y-2">
                                            <Label className="text-xs">Plazos permitidos (Precio: ${editingMsiItem.price} MXN)</Label>
                                            <div className="grid grid-cols-2 gap-2">
                                                {MSI_MONTH_OPTIONS.map((opt) => {
                                                    const checked = msiForm.msi_months.includes(opt.months);
                                                    return (
                                                        <button
                                                            key={opt.months}
                                                            type="button"
                                                            onClick={() =>
                                                                setMsiForm({
                                                                    ...msiForm,
                                                                    msi_months: checked
                                                                        ? msiForm.msi_months.filter((m) => m !== opt.months)
                                                                        : [...msiForm.msi_months, opt.months].sort((a, b) => a - b),
                                                                })
                                                            }
                                                            className={`flex items-center justify-between rounded-lg border px-3 py-2 text-xs font-semibold ${
                                                                checked
                                                                    ? 'border-indigo-500 bg-indigo-600 text-white'
                                                                    : 'border-neutral-200 bg-white text-neutral-700'
                                                            }`}
                                                        >
                                                            <span>{opt.months} MSI</span>
                                                            <span className="text-[10px] opacity-80">mín. ${opt.minAmount}</span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>

                                        <label className="flex items-center justify-between rounded-xl border border-neutral-200 p-3 text-xs font-medium">
                                            <span>¿Permitir MSI con cupones de descuento?</span>
                                            <input
                                                type="checkbox"
                                                checked={msiForm.msi_allow_with_coupons}
                                                onChange={(e) =>
                                                    setMsiForm({ ...msiForm, msi_allow_with_coupons: e.target.checked })
                                                }
                                                className="h-4 w-4 rounded border-gray-300 text-indigo-600"
                                            />
                                        </label>
                                    </>
                                )}

                                <div className="flex justify-end gap-2 pt-2">
                                    <Button type="button" variant="outline" size="sm" onClick={() => setEditingMsiItem(null)}>
                                        Cancelar
                                    </Button>
                                    <Button type="submit" size="sm" disabled={savingMsi} className="bg-indigo-600 hover:bg-indigo-700 text-white">
                                        {savingMsi ? 'Guardando...' : 'Guardar MSI'}
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

SchedulesIndex.layout = (page: any) => (
    <AppLayout breadcrumbs={[
        { title: 'Panel de Control', href: '/admin' },
        { title: 'Programación de Cursos', href: '/admin/registro/programacion' },
    ]}>
        {page}
    </AppLayout>
);
