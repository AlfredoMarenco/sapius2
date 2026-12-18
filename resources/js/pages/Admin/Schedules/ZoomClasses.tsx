import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import {
    ArrowLeft,
    Calendar,
    CheckCircle2,
    Clock,
    Edit3,
    ExternalLink,
    Filter,
    Plus,
    Radio,
    Search,
    Trash2,
    Video,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Textarea } from '@/components/ui/textarea';

interface LessonOption {
    id: number;
    title: string;
}

interface ModuleOption {
    id: number;
    title: string;
    lessons: LessonOption[];
}

interface ZoomClassItem {
    id: number;
    title: string;
    description: string | null;
    creation_mode: 'auto' | 'manual';
    meeting_number: string;
    passcode: string | null;
    scheduled_at: string | null;
    scheduled_at_formatted: string | null;
    ends_at_formatted: string | null;
    duration_minutes: number;
    status: 'scheduled' | 'live' | 'ended' | 'cancelled';
    computed_status: 'scheduled' | 'live' | 'ended' | 'cancelled';
    is_active: boolean;
    module_id: number | null;
    module_title: string | null;
    leccion_id: number | null;
    lesson_title: string | null;
    instructor_name: string | null;
    has_start_url: boolean;
}

interface CohortOption {
    id: number;
    course_id: number;
    course_title: string;
    internal_id: string;
    is_active: boolean;
}

interface ZoomClassesProps {
    cohort: {
        id: number;
        course_id: number;
        course_title: string;
        internal_id: string;
        instructor_name: string;
    };
    availableCohorts?: CohortOption[];
    modules: ModuleOption[];
    zoomClasses: ZoomClassItem[];
    routePrefix: 'admin' | 'instructor';
    apiConfigured: boolean;
    sdkConfigured: boolean;
}

export default function ZoomClasses({
    cohort,
    availableCohorts = [],
    modules = [],
    zoomClasses = [],
    routePrefix,
    apiConfigured,
    sdkConfigured,
}: ZoomClassesProps) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const [cohortQuery, setCohortQuery] = useState('');
    const [classSearch, setClassSearch] = useState('');
    const [moduleFilter, setModuleFilter] = useState<string>('all');
    const [statusFilter, setStatusFilter] = useState<string>('all');

    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingClass, setEditingClass] = useState<ZoomClassItem | null>(null);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [form, setForm] = useState({
        title: '',
        description: '',
        creation_mode: apiConfigured ? 'auto' : 'manual',
        meeting_input: '',
        passcode: '',
        scheduled_at: '',
        duration_minutes: 60,
        module_id: '',
        leccion_id: '',
    });

    const resetForm = () => {
        setForm({
            title: '',
            description: '',
            creation_mode: apiConfigured ? 'auto' : 'manual',
            meeting_input: '',
            passcode: '',
            scheduled_at: '',
            duration_minutes: 60,
            module_id: '',
            leccion_id: '',
        });
    };

    const openCreateModal = () => {
        setEditingClass(null);
        resetForm();
        setIsModalOpen(true);
    };

    const openEditModal = (zc: ZoomClassItem) => {
        setEditingClass(zc);
        setForm({
            title: zc.title,
            description: zc.description ?? '',
            creation_mode: zc.creation_mode,
            meeting_input: zc.meeting_number ?? '',
            passcode: zc.passcode ?? '',
            scheduled_at: zc.scheduled_at ?? '',
            duration_minutes: zc.duration_minutes || 60,
            module_id: zc.module_id ? String(zc.module_id) : '',
            leccion_id: zc.leccion_id ? String(zc.leccion_id) : '',
        });
        setIsModalOpen(true);
    };

    const selectedModule = modules.find((m) => String(m.id) === String(form.module_id));

    const filteredCohorts = useMemo(() => {
        const q = cohortQuery.trim().toLowerCase();
        if (!q) return availableCohorts;
        return availableCohorts.filter(
            (c) =>
                c.course_title.toLowerCase().includes(q) ||
                c.internal_id.toLowerCase().includes(q) ||
                String(c.id) === q,
        );
    }, [availableCohorts, cohortQuery]);

    const filteredZoomClasses = useMemo(() => {
        const q = classSearch.trim().toLowerCase();
        return zoomClasses.filter((zc) => {
            if (q) {
                const matchesText =
                    zc.title.toLowerCase().includes(q) ||
                    zc.meeting_number.toLowerCase().includes(q) ||
                    (zc.module_title || '').toLowerCase().includes(q) ||
                    (zc.lesson_title || '').toLowerCase().includes(q);
                if (!matchesText) return false;
            }
            if (moduleFilter === 'general') {
                if (zc.module_id !== null) return false;
            } else if (moduleFilter !== 'all') {
                if (String(zc.module_id ?? '') !== moduleFilter) return false;
            }
            if (statusFilter !== 'all' && zc.computed_status !== statusFilter) {
                return false;
            }
            return true;
        });
    }, [zoomClasses, classSearch, moduleFilter, statusFilter]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        const payload = {
            ...form,
            module_id: form.module_id ? Number(form.module_id) : null,
            leccion_id: form.leccion_id ? Number(form.leccion_id) : null,
        };

        setIsSubmitting(true);

        if (editingClass) {
            router.put(`/${routePrefix}/zoom-classes/${editingClass.id}`, payload, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    setEditingClass(null);
                    resetForm();
                },
                onFinish: () => setIsSubmitting(false),
            });
            return;
        }

        router.post(`/${routePrefix}/schedules/${cohort.id}/zoom-classes`, payload, {
            onSuccess: () => {
                setIsModalOpen(false);
                resetForm();
            },
            onFinish: () => setIsSubmitting(false),
        });
    };

    const handleStatusChange = (id: number, status: 'live' | 'ended' | 'scheduled') => {
        router.put(`/${routePrefix}/zoom-classes/${id}`, { status });
    };

    const handleDelete = (id: number) => {
        if (confirm('¿Eliminar esta clase en vivo de Zoom?')) {
            router.delete(`/${routePrefix}/zoom-classes/${id}`);
        }
    };

    const backHref =
        routePrefix === 'instructor'
            ? `/instructor/cursos/${cohort.course_id}/view?cohort_id=${cohort.id}`
            : '/admin/registro/programacion';

    return (
        <>
            <Head title={`Clases Zoom - ${cohort.course_title}`} />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Link
                            href={backHref}
                            className="mb-1 inline-flex items-center text-xs font-medium text-neutral-500 hover:text-neutral-800"
                        >
                            <ArrowLeft className="mr-1 h-3.5 w-3.5" /> Regresar
                        </Link>
                        <h1 className="flex items-center gap-2 text-xl font-bold tracking-tight text-[#101E33] sm:text-2xl dark:text-neutral-100">
                            <Video className="h-6 w-6 text-blue-600" />
                            Clases en Vivo (Zoom)
                        </h1>
                        <p className="mt-0.5 text-xs text-neutral-500 sm:text-sm">
                            {cohort.course_title} • <span className="font-semibold">{cohort.internal_id}</span> • Instructor:{' '}
                            {cohort.instructor_name}
                        </p>
                    </div>

                    <Button
                        size="sm"
                        onClick={openCreateModal}
                        className="h-9 gap-2 self-start rounded-lg bg-[#FF6B52] px-4 text-xs font-semibold text-white hover:bg-[#F0563C] sm:self-auto sm:text-sm"
                    >
                        <Plus className="h-4 w-4" /> Programar Clase Zoom
                    </Button>
                </div>

                {/* Selector Rápido de Curso / Cohorte */}
                {availableCohorts.length > 1 && (
                    <div className="rounded-xl border border-neutral-200/80 bg-white p-3.5 shadow-xs dark:border-neutral-800 dark:bg-neutral-900">
                        <div className="mb-2 flex items-center gap-2 text-xs font-semibold text-neutral-600 dark:text-neutral-300">
                            <Filter className="h-3.5 w-3.5 text-blue-600" />
                            Cambiar rápidamente de Curso o Cohorte
                        </div>
                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-12">
                            <div className="relative sm:col-span-5">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-neutral-400" />
                                <Input
                                    type="text"
                                    placeholder="Filtrar curso o grupo (ej. Manejo de servicios...)"
                                    value={cohortQuery}
                                    onChange={(e) => setCohortQuery(e.target.value)}
                                    className="h-9 pl-9 text-xs"
                                />
                            </div>
                            <div className="sm:col-span-7">
                                <select
                                    className="h-9 w-full rounded-lg border border-neutral-200 bg-transparent px-3 text-xs font-medium dark:border-neutral-700"
                                    value={cohort.id}
                                    onChange={(e) => {
                                        const nextId = e.target.value;
                                        if (nextId && Number(nextId) !== cohort.id) {
                                            router.get(`/${routePrefix}/schedules/${nextId}/zoom-classes`);
                                        }
                                    }}
                                >
                                    {filteredCohorts.length === 0 ? (
                                        <option value={cohort.id}>Sin coincidencias para "{cohortQuery}"</option>
                                    ) : (
                                        filteredCohorts.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                #{c.id} — {c.course_title} ({c.internal_id}){c.is_active ? '' : ' [Inactivo]'}
                                            </option>
                                        ))
                                    )}
                                </select>
                            </div>
                        </div>
                    </div>
                )}

                {/* Estado de configuración */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div className="flex items-center justify-between rounded-xl border border-neutral-200/80 bg-white p-3.5 text-xs dark:border-neutral-800 dark:bg-neutral-900">
                        <span className="font-medium text-neutral-600 dark:text-neutral-300">
                            Zoom API (Creación Automática S2S)
                        </span>
                        <Badge variant={apiConfigured ? 'outline' : 'secondary'} className={apiConfigured ? 'border-emerald-300 text-emerald-700' : ''}>
                            {apiConfigured ? 'Configurada' : 'Solo Modo Manual'}
                        </Badge>
                    </div>
                    <div className="flex items-center justify-between rounded-xl border border-neutral-200/80 bg-white p-3.5 text-xs dark:border-neutral-800 dark:bg-neutral-900">
                        <span className="font-medium text-neutral-600 dark:text-neutral-300">
                            Zoom Meeting SDK (Sala Embebida)
                        </span>
                        <Badge variant={sdkConfigured ? 'outline' : 'destructive'} className={sdkConfigured ? 'border-emerald-300 text-emerald-700' : ''}>
                            {sdkConfigured ? 'Activo' : 'Pendiente .env'}
                        </Badge>
                    </div>
                </div>

                {/* Filtros de Clases Zoom */}
                {zoomClasses.length > 0 && (
                    <div className="grid grid-cols-1 gap-2.5 rounded-xl border border-neutral-200/80 bg-white p-3 shadow-xs sm:grid-cols-12 dark:border-neutral-800 dark:bg-neutral-900">
                        <div className="relative sm:col-span-5">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-neutral-400" />
                            <Input
                                type="text"
                                placeholder="Buscar clase por título, Meeting ID o lección..."
                                value={classSearch}
                                onChange={(e) => setClassSearch(e.target.value)}
                                className="h-9 pl-9 text-xs"
                            />
                        </div>
                        <div className="sm:col-span-4">
                            <select
                                className="h-9 w-full rounded-lg border border-neutral-200 bg-transparent px-2.5 text-xs dark:border-neutral-700"
                                value={moduleFilter}
                                onChange={(e) => setModuleFilter(e.target.value)}
                            >
                                <option value="all">Todos los módulos</option>
                                <option value="general">General del curso</option>
                                {modules.map((m) => (
                                    <option key={m.id} value={String(m.id)}>
                                        {m.title}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="sm:col-span-3">
                            <select
                                className="h-9 w-full rounded-lg border border-neutral-200 bg-transparent px-2.5 text-xs dark:border-neutral-700"
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                            >
                                <option value="all">Todos los estatus</option>
                                <option value="live">En vivo</option>
                                <option value="scheduled">Programadas</option>
                                <option value="ended">Finalizadas</option>
                            </select>
                        </div>
                    </div>
                )}

                {/* Lista de Clases */}
                {filteredZoomClasses.length === 0 ? (
                    <Card className="p-12 text-center text-neutral-400">
                        <Video className="mx-auto mb-3 h-12 w-12 opacity-30" />
                        <h3 className="font-semibold text-neutral-700 dark:text-neutral-300">
                            {zoomClasses.length === 0
                                ? 'No hay clases en vivo programadas para este grupo'
                                : 'No se encontraron clases con los filtros aplicados'}
                        </h3>
                        <p className="mt-1 text-xs">
                            {zoomClasses.length === 0
                                ? 'Programa una nueva sesión de Zoom para que aparezca en el calendario y temario de tus alumnos.'
                                : 'Prueba limpiando el texto de búsqueda o cambiando el filtro de módulo/estatus.'}
                        </p>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {filteredZoomClasses.map((zc) => (
                            <Card key={zc.id} className="border-neutral-200/80 shadow-xs dark:border-neutral-800">
                                <CardHeader className="pb-3">
                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                {zc.computed_status === 'live' ? (
                                                    <Badge className="bg-red-600 text-white">
                                                        <Radio className="mr-1 h-3 w-3" /> EN VIVO
                                                    </Badge>
                                                ) : zc.computed_status === 'ended' ? (
                                                    <Badge variant="secondary">Finalizada</Badge>
                                                ) : (
                                                    <Badge variant="outline" className="border-blue-300 text-blue-700">
                                                        Programada
                                                    </Badge>
                                                )}
                                                <Badge variant="outline" className="font-mono text-[11px]">
                                                    ID: {zc.meeting_number}
                                                </Badge>
                                                <Badge variant="outline" className="text-[11px]">
                                                    {zc.creation_mode === 'auto' ? 'Zoom API' : 'Manual'}
                                                </Badge>
                                            </div>
                                            <CardTitle className="text-base font-bold sm:text-lg">{zc.title}</CardTitle>
                                            <CardDescription className="flex flex-wrap items-center gap-3 text-xs">
                                                <span className="flex items-center gap-1">
                                                    <Calendar className="h-3.5 w-3.5" /> {zc.scheduled_at_formatted}
                                                </span>
                                                <span className="flex items-center gap-1">
                                                    <Clock className="h-3.5 w-3.5" /> {zc.duration_minutes} min (hasta{' '}
                                                    {zc.ends_at_formatted})
                                                </span>
                                                {zc.module_title && <span>Módulo: {zc.module_title}</span>}
                                                {zc.lesson_title && <span>Lección: {zc.lesson_title}</span>}
                                            </CardDescription>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2 lg:shrink-0">
                                            <Button asChild size="sm" className="h-8 bg-blue-600 text-xs text-white hover:bg-blue-700">
                                                <a href={`/${routePrefix}/zoom-classes/${zc.id}/host-launch`} target="_blank" rel="noreferrer">
                                                    <ExternalLink className="mr-1.5 h-3.5 w-3.5" /> Iniciar en Zoom App
                                                </a>
                                            </Button>
                                            <Button asChild size="sm" variant="outline" className="h-8 text-xs">
                                                <Link href={`/${routePrefix}/zoom-classes/${zc.id}/room`}>
                                                    <Video className="mr-1.5 h-3.5 w-3.5" /> Ver Sala en Sapius
                                                </Link>
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                className="h-8 text-xs"
                                                onClick={() => openEditModal(zc)}
                                            >
                                                <Edit3 className="mr-1.5 h-3.5 w-3.5" /> Editar
                                            </Button>
                                            {zc.status !== 'ended' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 text-xs text-emerald-700"
                                                    onClick={() => handleStatusChange(zc.id, 'ended')}
                                                >
                                                    <CheckCircle2 className="mr-1 h-3.5 w-3.5" /> Finalizar
                                                </Button>
                                            )}
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                className="h-8 w-8 p-0 text-neutral-400 hover:text-red-600"
                                                onClick={() => handleDelete(zc.id)}
                                                title="Eliminar clase"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </div>
                                </CardHeader>
                                {zc.description && (
                                    <CardContent className="pt-0 text-xs text-neutral-500">
                                        {zc.description}
                                    </CardContent>
                                )}
                            </Card>
                        ))}
                    </div>
                )}

                {/* Modal Crear / Editar Clase Zoom */}
                <Dialog
                    open={isModalOpen}
                    onOpenChange={(open) => {
                        setIsModalOpen(open);
                        if (!open) {
                            setEditingClass(null);
                        }
                    }}
                >
                    <DialogContent className="w-[95vw] max-w-2xl overflow-x-hidden p-0 sm:max-w-2xl md:max-w-3xl">
                        <DialogHeader className="border-b border-neutral-200/80 px-6 pt-6 pb-4 dark:border-neutral-800">
                            <DialogTitle className="flex items-center gap-2 text-lg font-bold text-[#101E33] dark:text-neutral-100">
                                <Video className="h-5 w-5 text-blue-600" />
                                {editingClass ? 'Editar Clase en Vivo (Zoom)' : 'Programar Clase en Vivo (Zoom)'}
                            </DialogTitle>
                            <DialogDescription className="text-xs text-neutral-500">
                                {cohort.course_title} • {cohort.internal_id}
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSubmit} className="flex flex-col">
                            <div className="max-h-[72vh] space-y-5 overflow-x-hidden overflow-y-auto px-6 py-5">
                                {errors && Object.keys(errors).length > 0 && (
                                    <div className="rounded-lg border border-red-200 bg-red-50 p-3.5 text-xs break-words whitespace-pre-wrap text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300">
                                        {Object.values(errors).map((err, i) => (
                                            <p key={i}>{err}</p>
                                        ))}
                                    </div>
                                )}

                                {editingClass ? (
                                    <div className="flex items-center justify-between rounded-lg border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 text-xs dark:border-neutral-800 dark:bg-neutral-900/60">
                                        <span className="font-medium text-neutral-600 dark:text-neutral-300">Modo de reunión</span>
                                        <Badge variant="outline">
                                            {editingClass.creation_mode === 'auto' ? 'Automático (Zoom API)' : 'Manual (ID o Enlace)'}
                                        </Badge>
                                    </div>
                                ) : (
                                    <div className="space-y-1.5">
                                        <Label className="text-sm font-medium">Modo de Creación</Label>
                                        <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                            <button
                                                type="button"
                                                disabled={!apiConfigured}
                                                onClick={() => setForm({ ...form, creation_mode: 'auto' })}
                                                className={`rounded-xl border p-3.5 text-left text-xs transition-colors ${
                                                    form.creation_mode === 'auto'
                                                        ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300'
                                                        : 'border-neutral-200 text-neutral-600 hover:border-neutral-300 dark:border-neutral-700 dark:text-neutral-300'
                                                } ${!apiConfigured ? 'cursor-not-allowed opacity-50' : ''}`}
                                            >
                                                <div className="text-sm font-semibold">Automático (Zoom API)</div>
                                                <div className="mt-0.5 text-xs opacity-80">Crea la reunión automáticamente en Zoom</div>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setForm({ ...form, creation_mode: 'manual' })}
                                                className={`rounded-xl border p-3.5 text-left text-xs transition-colors ${
                                                    form.creation_mode === 'manual'
                                                        ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300'
                                                        : 'border-neutral-200 text-neutral-600 hover:border-neutral-300 dark:border-neutral-700 dark:text-neutral-300'
                                                }`}
                                            >
                                                <div className="text-sm font-semibold">Manual (ID o Enlace)</div>
                                                <div className="mt-0.5 text-xs opacity-80">Pega tu link o Meeting ID existente</div>
                                            </button>
                                        </div>
                                    </div>
                                )}

                                <div className="space-y-1.5">
                                    <Label className="text-sm font-medium">Título de la Clase</Label>
                                    <Input
                                        required
                                        className="h-10 text-sm"
                                        placeholder="Ej: Repaso Módulo 1 - Cardiología"
                                        value={form.title}
                                        onChange={(e) => setForm({ ...form, title: e.target.value })}
                                    />
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                                    <div className="space-y-1.5 sm:col-span-7">
                                        <Label className="text-sm font-medium">Fecha y Hora de Inicio</Label>
                                        <Input
                                            type="datetime-local"
                                            required
                                            className="h-10 text-sm"
                                            value={form.scheduled_at}
                                            onChange={(e) => setForm({ ...form, scheduled_at: e.target.value })}
                                        />
                                    </div>
                                    <div className="space-y-1.5 sm:col-span-5">
                                        <Label className="text-sm font-medium">Duración (minutos)</Label>
                                        <Input
                                            type="number"
                                            min={15}
                                            max={480}
                                            required
                                            className="h-10 text-sm"
                                            value={form.duration_minutes}
                                            onChange={(e) => setForm({ ...form, duration_minutes: Number(e.target.value) || 60 })}
                                        />
                                    </div>
                                </div>

                                {form.creation_mode === 'manual' && (
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                                        <div className="space-y-1.5 sm:col-span-7">
                                            <Label className="text-sm font-medium">Enlace de Zoom o Meeting ID</Label>
                                            <Input
                                                required
                                                className="h-10 text-sm"
                                                placeholder="https://zoom.us/j/... o 81234567890"
                                                value={form.meeting_input}
                                                onChange={(e) => setForm({ ...form, meeting_input: e.target.value })}
                                            />
                                        </div>
                                        <div className="space-y-1.5 sm:col-span-5">
                                            <Label className="text-sm font-medium">Código de Acceso (Passcode)</Label>
                                            <Input
                                                className="h-10 text-sm"
                                                placeholder="Opcional si viene en el link"
                                                value={form.passcode}
                                                onChange={(e) => setForm({ ...form, passcode: e.target.value })}
                                            />
                                        </div>
                                    </div>
                                )}

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="min-w-0 space-y-1.5">
                                        <Label className="text-sm font-medium">Módulo (Opcional)</Label>
                                        <select
                                            className="h-10 w-full truncate rounded-lg border border-neutral-300 bg-white px-3 pr-8 text-sm shadow-2xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none dark:border-neutral-700 dark:bg-neutral-900"
                                            value={form.module_id}
                                            onChange={(e) => setForm({ ...form, module_id: e.target.value, leccion_id: '' })}
                                        >
                                            <option value="">General del curso</option>
                                            {modules.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.title}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="min-w-0 space-y-1.5">
                                        <Label className="text-sm font-medium">Lección (Opcional)</Label>
                                        <select
                                            className="h-10 w-full truncate rounded-lg border border-neutral-300 bg-white px-3 pr-8 text-sm shadow-2xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-900"
                                            value={form.leccion_id}
                                            onChange={(e) => setForm({ ...form, leccion_id: e.target.value })}
                                            disabled={!selectedModule}
                                        >
                                            <option value="">Todo el módulo</option>
                                            {selectedModule?.lessons.map((l) => (
                                                <option key={l.id} value={l.id}>
                                                    {l.title}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-sm font-medium">Descripción / Notas (Opcional)</Label>
                                    <Textarea
                                        rows={3}
                                        className="text-sm"
                                        placeholder="Indicaciones previas para los alumnos..."
                                        value={form.description}
                                        onChange={(e) => setForm({ ...form, description: e.target.value })}
                                    />
                                </div>
                            </div>

                            <DialogFooter className="border-t border-neutral-200/80 bg-neutral-50/70 px-6 py-4 dark:border-neutral-800 dark:bg-neutral-900/50">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={isSubmitting}
                                    onClick={() => setIsModalOpen(false)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={isSubmitting}
                                    className="h-9 rounded-lg bg-[#FF6B52] px-5 font-semibold text-white hover:bg-[#F0563C]"
                                >
                                    {isSubmitting
                                        ? 'Guardando...'
                                        : editingClass
                                          ? 'Guardar Cambios'
                                          : 'Guardar Clase Zoom'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

ZoomClasses.layout = {
    breadcrumbs: [
        { title: 'Programación', href: '#' },
        { title: 'Clases Zoom', href: '#' },
    ],
};
