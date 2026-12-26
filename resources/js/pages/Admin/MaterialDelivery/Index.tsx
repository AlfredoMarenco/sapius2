/**
 * Panel administrativo de entregas presenciales y envíos físicos de material didáctico.
 * Coordina filtros, sincronización de matrículas, guías manuales, cotización/emisión individual
 * y en lote (Skydropx/SoloEnvíos), presets de paquete, origen y recolecciones.
 */
import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    Package,
    Truck,
    School,
    Plus,
    Pencil,
    Trash2,
    CheckCircle2,
    RotateCcw,
    AlertTriangle,
    X,
    MapPin,
    FileDown,
    RefreshCw,
    Calculator,
    Loader2,
} from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface ShipmentItem {
    id: number;
    student_name: string;
    student_email: string;
    course_title: string;
    cohort_label: string;
    scheduled_course_id: number;
    delivery_mode: 'home' | 'classroom' | 'none';
    status: string;
    is_late_cutoff: boolean;
    address_summary?: string | null;
    carrier?: string | null;
    tracking_number?: string | null;
    tracking_url?: string | null;
    label_url?: string | null;
    classroom_notes?: string | null;
    package_preset_name?: string | null;
    university_name?: string | null;
    yucatan_university_id?: number | null;
    yucatan_university_short?: string | null;
    payment_settled?: boolean;
    docs_validated?: boolean;
    has_id_document?: boolean;
    shipment_number?: number;
    reship_charge_amount?: number | null;
    reship_paid_at?: string | null;
    pickup_id?: string | null;
    pickup_scheduled_date?: string | null;
    auto_pickup_date?: string | null;
}

interface YucatanUniversityItem {
    id: number;
    name: string;
    short_name: string;
    city: string;
    delivery_point?: string | null;
    delivery_time_window?: string | null;
    delivery_instructions?: string | null;
}

interface OriginAddress {
    name?: string | null;
    company?: string | null;
    phone?: string | null;
    email?: string | null;
    street?: string | null;
    ext_number?: string | null;
    int_number?: string | null;
    neighborhood?: string | null;
    postal_code?: string | null;
    city?: string | null;
    state?: string | null;
}

interface QuoteRate {
    provider: string;
    rate_id: string;
    quotation_id?: string | null;
    carrier_name: string;
    service_name: string;
    days?: number | string | null;
    total: number;
    pickup?: boolean | string | null;
    exceeds_cost_cap?: boolean;
    is_slow_delivery?: boolean;
    is_recommended?: boolean;
}

interface PackagePreset {
    id: number;
    name: string;
    description?: string | null;
    weight_grams: number;
    length_cm: number;
    width_cm: number;
    height_cm: number;
    is_active?: boolean;
}

interface ProviderStatus {
    name: string;
    mode: 'sandbox' | 'production' | string;
    configured: boolean;
}

interface Props {
    shipments: ShipmentItem[];
    classroomShipments?: ShipmentItem[];
    packagePresets: PackagePreset[];
    cohorts?: Array<{ id: number; label: string }>;
    universities?: YucatanUniversityItem[];
    providersStatus?: {
        skydropx?: ProviderStatus;
        solo_envios?: ProviderStatus;
    };
    originAddress?: OriginAddress | null;
    filters?: {
        scheduled_course_id?: string | number | null;
        status?: string | null;
        late_only?: boolean;
    };
}

// === Componente Principal ===

export default function MaterialDeliveryIndex({
    shipments = [],
    classroomShipments,
    packagePresets = [],
    cohorts = [],
    universities = [],
    providersStatus = {},
    originAddress = null,
    filters = {},
}: Props) {
    const [activeTab, setActiveTab] = useState<'home' | 'classroom' | 'presets'>('home');

    // Filtros Tab 1
    const [cohortFilter, setCohortFilter] = useState<string>(
        filters.scheduled_course_id ? String(filters.scheduled_course_id) : '',
    );
    const [statusFilter, setStatusFilter] = useState<string>(filters.status ?? '');
    const [lateOnly, setLateOnly] = useState<boolean>(Boolean(filters.late_only));

    // Modal Guía Manual
    const [guideShipment, setGuideShipment] = useState<ShipmentItem | null>(null);
    const [guideForm, setGuideForm] = useState({ carrier: '', tracking_number: '', tracking_url: '' });
    const [savingGuide, setSavingGuide] = useState(false);

    // Modal Cambiar Modalidad
    const [modeShipment, setModeShipment] = useState<ShipmentItem | null>(null);
    const [newMode, setNewMode] = useState<'home' | 'classroom' | 'none'>('home');
    const [savingMode, setSavingMode] = useState(false);

    // Nota opcional aula
    const [classroomNote, setClassroomNote] = useState<Record<number, string>>({});

    // Modal CRUD Preset
    const [presetModalOpen, setPresetModalOpen] = useState(false);
    const [editingPreset, setEditingPreset] = useState<PackagePreset | null>(null);
    const [presetForm, setPresetForm] = useState({
        name: '',
        description: '',
        weight_grams: '500',
        length_cm: '25',
        width_cm: '20',
        height_cm: '10',
    });
    const [savingPreset, setSavingPreset] = useState(false);

    // Modal Dirección Remitente Sapius
    const [originModalOpen, setOriginModalOpen] = useState(false);
    const [savingOrigin, setSavingOrigin] = useState(false);
    const [originForm, setOriginForm] = useState({
        name: originAddress?.name ?? '',
        company: originAddress?.company ?? '',
        phone: originAddress?.phone ?? '',
        email: originAddress?.email ?? '',
        street: originAddress?.street ?? '',
        ext_number: originAddress?.ext_number ?? '',
        int_number: originAddress?.int_number ?? '',
        neighborhood: originAddress?.neighborhood ?? '',
        postal_code: originAddress?.postal_code ?? '',
        city: originAddress?.city ?? '',
        state: originAddress?.state ?? '',
    });

    // Modal Cotizar y Generar Guía
    const [quoteShipment, setQuoteShipment] = useState<ShipmentItem | null>(null);
    const [quoting, setQuoting] = useState(false);
    const [quoteRates, setQuoteRates] = useState<QuoteRate[]>([]);
    const [quoteWarnings, setQuoteWarnings] = useState<string[]>([]);
    const [quoteError, setQuoteError] = useState<string | null>(null);
    const [emittingRateId, setEmittingRateId] = useState<string | null>(null);

    // Sincronizar Rastreo
    const [syncingId, setSyncingId] = useState<number | null>(null);

    // Fase 4: Selección por lote, Recolección y Filtro por Universidad
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [universityFilter, setUniversityFilter] = useState<string>('');
    const [pickupModalOpen, setPickupModalOpen] = useState(false);
    const [pickupDate, setPickupDate] = useState<string>(new Date().toISOString().slice(0, 10));
    const [pickupStart, setPickupStart] = useState<string>('09:00');
    const [pickupEnd, setPickupEnd] = useState<string>('18:00');
    const [savingPickup, setSavingPickup] = useState(false);

    const [batchModalOpen, setBatchModalOpen] = useState(false);
    const [batchQuoting, setBatchQuoting] = useState(false);
    const [batchEmitting, setBatchEmitting] = useState(false);
    const [batchItems, setBatchItems] = useState<any[]>([]);
    const [batchSelectedRates, setBatchSelectedRates] = useState<Record<number, string>>({});

    // Modal Editar Punto / Horario Universidad (Yucatán)
    const [editingUni, setEditingUni] = useState<YucatanUniversityItem | null>(null);
    const [uniForm, setUniForm] = useState({
        delivery_point: '',
        delivery_time_window: '',
        delivery_instructions: '',
    });
    const [savingUni, setSavingUni] = useState(false);
    const [syncingEnrollments, setSyncingEnrollments] = useState(false);

    // === Sincronización, Filtros, Modos y Presets ===

    const handleSyncEnrollments = () => {
        setSyncingEnrollments(true);
        router.post(
            '/admin/envios/sync-enrollments',
            { scheduled_course_id: cohortFilter ? Number(cohortFilter) : undefined },
            {
                preserveScroll: true,
                onFinish: () => setSyncingEnrollments(false),
            },
        );
    };

    const safeShipments: ShipmentItem[] = Array.isArray(shipments)
        ? shipments
        : Array.isArray((shipments as any)?.data)
          ? (shipments as any).data
          : [];
    const safePresets: PackagePreset[] = Array.isArray(packagePresets) ? packagePresets : [];
    const safeCohorts = Array.isArray(cohorts) ? cohorts : [];
    const safeUniversities: YucatanUniversityItem[] = Array.isArray(universities) ? universities : [];
    const selectedUni = safeUniversities.find((u) => String(u.id) === universityFilter) ?? null;

    const homeList = safeShipments.filter((s) => s.delivery_mode === 'home');
    const rawClassroomList = Array.isArray(classroomShipments)
        ? classroomShipments
        : safeShipments.filter((s) => s.delivery_mode === 'classroom');
    const classroomList = universityFilter
        ? rawClassroomList.filter((s) => String(s.yucatan_university_id ?? '') === universityFilter)
        : rawClassroomList;

    const applyFilters = (overrides?: {
        scheduled_course_id?: string;
        status?: string;
        late_only?: boolean;
    }) => {
        const nextCohort = overrides?.scheduled_course_id ?? cohortFilter;
        const nextStatus = overrides?.status ?? statusFilter;
        const nextLate = overrides?.late_only ?? lateOnly;

        router.get(
            '/admin/envios',
            {
                scheduled_course_id: nextCohort || undefined,
                status: nextStatus || undefined,
                late_only: nextLate ? 1 : undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleSaveGuide = (e: React.FormEvent) => {
        e.preventDefault();
        if (!guideShipment) return;
        setSavingGuide(true);
        router.post(
            `/admin/envios/${guideShipment.id}/manual-guide`,
            guideForm,
            {
                preserveScroll: true,
                onSuccess: () => setGuideShipment(null),
                onFinish: () => setSavingGuide(false),
            },
        );
    };

    const handleSaveMode = (e: React.FormEvent) => {
        e.preventDefault();
        if (!modeShipment) return;
        setSavingMode(true);
        router.patch(
            `/admin/envios/${modeShipment.id}/mode`,
            { delivery_mode: newMode },
            {
                preserveScroll: true,
                onSuccess: () => setModeShipment(null),
                onFinish: () => setSavingMode(false),
            },
        );
    };

    const openCreatePreset = () => {
        setEditingPreset(null);
        setPresetForm({
            name: '',
            description: '',
            weight_grams: '500',
            length_cm: '25',
            width_cm: '20',
            height_cm: '10',
        });
        setPresetModalOpen(true);
    };

    const openEditPreset = (preset: PackagePreset) => {
        setEditingPreset(preset);
        setPresetForm({
            name: preset.name,
            description: preset.description ?? '',
            weight_grams: String(preset.weight_grams),
            length_cm: String(preset.length_cm),
            width_cm: String(preset.width_cm),
            height_cm: String(preset.height_cm),
        });
        setPresetModalOpen(true);
    };

    const handleSavePreset = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingPreset(true);
        const payload = {
            name: presetForm.name,
            description: presetForm.description || null,
            weight_grams: Number(presetForm.weight_grams),
            length_cm: Number(presetForm.length_cm),
            width_cm: Number(presetForm.width_cm),
            height_cm: Number(presetForm.height_cm),
        };

        if (editingPreset) {
            router.put(`/admin/envios/presets/${editingPreset.id}`, payload, {
                preserveScroll: true,
                onSuccess: () => setPresetModalOpen(false),
                onFinish: () => setSavingPreset(false),
            });
        } else {
            router.post('/admin/envios/presets', payload, {
                preserveScroll: true,
                onSuccess: () => setPresetModalOpen(false),
                onFinish: () => setSavingPreset(false),
            });
        }
    };

    const openOriginModal = () => {
        setOriginForm({
            name: originAddress?.name ?? '',
            company: originAddress?.company ?? '',
            phone: originAddress?.phone ?? '',
            email: originAddress?.email ?? '',
            street: originAddress?.street ?? '',
            ext_number: originAddress?.ext_number ?? '',
            int_number: originAddress?.int_number ?? '',
            neighborhood: originAddress?.neighborhood ?? '',
            postal_code: originAddress?.postal_code ?? '',
            city: originAddress?.city ?? '',
            state: originAddress?.state ?? '',
        });
        setOriginModalOpen(true);
    };

    const handleSaveOrigin = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingOrigin(true);
        router.post('/admin/envios/origin', originForm, {
            preserveScroll: true,
            onSuccess: () => setOriginModalOpen(false),
            onFinish: () => setSavingOrigin(false),
        });
    };

    const normalizeWarnings = (items: unknown): string[] => {
        if (!Array.isArray(items)) return [];
        return items.map((item) => {
            if (typeof item === 'string') return item;
            if (item && typeof item === 'object') {
                const record = item as { provider?: string; message?: string };
                if (record.message) {
                    return record.provider ? `${record.provider}: ${record.message}` : record.message;
                }
                return JSON.stringify(item);
            }
            return String(item);
        });
    };

    // === Cotización, Guías y Tracking Individual ===

    const openQuoteModal = async (shipment: ShipmentItem) => {
        setQuoteShipment(shipment);
        setQuoting(true);
        setQuoteRates([]);
        setQuoteWarnings([]);
        setQuoteError(null);

        const csrfToken =
            document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

        try {
            const response = await fetch(`/admin/envios/${shipment.id}/quote`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });

            const data = await response.json();

            if (!response.ok) {
                const firstErr = normalizeWarnings(data?.errors)[0];
                setQuoteError(data?.message ?? firstErr ?? 'No se pudo obtener la cotización.');
                setQuoteWarnings(normalizeWarnings(data?.warnings));
                return;
            }

            setQuoteRates(Array.isArray(data?.rates) ? data.rates : []);
            const nextWarnings = [
                ...normalizeWarnings(data?.warnings),
                ...normalizeWarnings(data?.errors),
            ];
            if (nextWarnings.length > 0) {
                setQuoteWarnings(nextWarnings);
            }
        } catch {
            setQuoteError('Error de red al consultar las tarifas de envío.');
        } finally {
            setQuoting(false);
        }
    };

    const handleEmitLabel = (rate: QuoteRate) => {
        if (!quoteShipment) return;
        setQuoteError(null);
        setEmittingRateId(rate.rate_id);
        router.post(
            `/admin/envios/${quoteShipment.id}/emit-label`,
            {
                provider: rate.provider,
                rate_id: rate.rate_id,
                quotation_id: rate.quotation_id ?? null,
                total: rate.total,
                carrier_name: rate.carrier_name,
                service_name: rate.service_name,
            },
            {
                preserveScroll: true,
                onSuccess: () => setQuoteShipment(null),
                onError: (errs) => {
                    const errMap = errs as Record<string, string>;
                    setQuoteError(
                        errMap?.shipping ||
                            Object.values(errMap)[0] ||
                            'No se pudo emitir la guía.',
                    );
                },
                onFinish: () => setEmittingRateId(null),
            },
        );
    };

    const handleSyncTracking = (shipmentId: number) => {
        setSyncingId(shipmentId);
        router.post(
            `/admin/envios/${shipmentId}/sync-tracking`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setSyncingId(null),
            },
        );
    };

    const toggleSelectShipment = (id: number) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    // === Envíos en Lote y Recolecciones ===

    const handleOpenBatchQuote = async () => {
        if (selectedIds.length === 0) return;
        setBatchModalOpen(true);
        setBatchQuoting(true);
        setBatchItems([]);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        try {
            const res = await fetch('/admin/envios/batch-quote', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ shipment_ids: selectedIds }),
            });
            const data = await res.json();
            const items = Array.isArray(data?.items) ? data.items : [];
            setBatchItems(items);
            const initRates: Record<number, string> = {};
            items.forEach((it: any) => {
                if (it.selected_rate?.rate_id) {
                    initRates[it.shipment_id] = it.selected_rate.rate_id;
                }
            });
            setBatchSelectedRates(initRates);
        } finally {
            setBatchQuoting(false);
        }
    };

    const handleEmitBatch = async () => {
        const selections = batchItems
            .filter((it) => it.eligible && batchSelectedRates[it.shipment_id])
            .map((it) => {
                const rate = (it.rates || []).find((r: any) => r.rate_id === batchSelectedRates[it.shipment_id]);
                return {
                    shipment_id: it.shipment_id,
                    provider: rate?.provider || 'skydropx',
                    rate_id: rate?.rate_id,
                    quotation_id: rate?.quotation_id || null,
                    total: rate?.total ?? null,
                    carrier_name: rate?.carrier_name || null,
                    service_name: rate?.service_name || null,
                };
            });

        if (selections.length === 0) return;
        setBatchEmitting(true);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        try {
            await fetch('/admin/envios/batch-emit', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ selections }),
            });
            setBatchModalOpen(false);
            setSelectedIds([]);
            router.reload({ only: ['shipments'] });
        } finally {
            setBatchEmitting(false);
        }
    };

    const handleSchedulePickup = (e: React.FormEvent) => {
        e.preventDefault();
        if (selectedIds.length === 0) return;
        setSavingPickup(true);
        router.post(
            '/admin/envios/pickups',
            {
                shipment_ids: selectedIds,
                scheduled_date: pickupDate,
                time_window_start: pickupStart,
                time_window_end: pickupEnd,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPickupModalOpen(false);
                    setSelectedIds([]);
                },
                onFinish: () => setSavingPickup(false),
            },
        );
    };

    // === Renderizado Principal y Modales ===

    return (
        <>
            <Head title="Logística y Envíos" />

            <div className="w-full space-y-6 p-4 sm:p-6 lg:p-8">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Logística y Envíos</h1>
                        <p className="text-sm text-muted-foreground">
                            Gestiona envíos a domicilio, entregas personales en Universidades (Yucatán) y catálogo de kits.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="gap-1.5"
                        disabled={syncingEnrollments}
                        onClick={handleSyncEnrollments}
                    >
                        <RefreshCw className={`h-3.5 w-3.5 ${syncingEnrollments ? 'animate-spin' : ''}`} />
                        {syncingEnrollments ? 'Sincronizando...' : 'Sincronizar inscritos'}
                    </Button>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-2 border-b border-border pb-2">
                    <Button
                        type="button"
                        variant={activeTab === 'home' ? 'default' : 'ghost'}
                        size="sm"
                        className="gap-2"
                        onClick={() => setActiveTab('home')}
                    >
                        <Truck className="h-4 w-4" /> Envíos a Domicilio ({homeList.length})
                    </Button>
                    <Button
                        type="button"
                        variant={activeTab === 'classroom' ? 'default' : 'ghost'}
                        size="sm"
                        className="gap-2"
                        onClick={() => setActiveTab('classroom')}
                    >
                        <School className="h-4 w-4" /> Entregas en Universidades (Yucatán) ({classroomList.length})
                    </Button>
                    <Button
                        type="button"
                        variant={activeTab === 'presets' ? 'default' : 'ghost'}
                        size="sm"
                        className="gap-2"
                        onClick={() => setActiveTab('presets')}
                    >
                        <Package className="h-4 w-4" /> Catálogo de Kits / Paquetes ({safePresets.length})
                    </Button>
                </div>

                {/* TAB 1: ENVÍOS A DOMICILIO */}
                {activeTab === 'home' && (
                    <div className="space-y-4">
                        {/* Indicador Sandbox/Prod + Dirección Remitente Sapius */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            {[
                                { key: 'skydropx', label: 'Skydropx', data: providersStatus.skydropx },
                                { key: 'solo_envios', label: 'Solo Envíos', data: providersStatus.solo_envios },
                            ].map(({ key, label, data }) => (
                                <Card key={key} className="border-border">
                                    <CardContent className="flex items-center justify-between p-4">
                                        <div>
                                            <p className="text-sm font-semibold">{label}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {data?.configured ? 'Credenciales configuradas' : 'Pendiente de configurar'}
                                            </p>
                                        </div>
                                        <Badge variant={data?.mode === 'production' ? 'default' : 'secondary'}>
                                            {data?.mode === 'production' ? 'Producción' : 'Sandbox'}
                                        </Badge>
                                    </CardContent>
                                </Card>
                            ))}
                            <Card className="border-border">
                                <CardContent className="flex items-center justify-between gap-2 p-4">
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">Remitente Sapius</p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {originAddress?.postal_code
                                                ? `${originAddress.city ?? ''}, CP ${originAddress.postal_code}`
                                                : 'Sin dirección configurada'}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="shrink-0 gap-1.5 text-xs"
                                        onClick={openOriginModal}
                                    >
                                        <MapPin className="h-3.5 w-3.5" /> Dirección Remitente Sapius
                                    </Button>
                                </CardContent>
                            </Card>
                        </div>

                        {/* Filtros */}
                        <Card>
                            <CardContent className="grid grid-cols-1 gap-3 p-4 sm:grid-cols-4">
                                <div>
                                    <Label className="text-xs">Cohorte</Label>
                                    <select
                                        className="mt-1 h-9 w-full rounded-md border border-border bg-background px-2.5 text-xs"
                                        value={cohortFilter}
                                        onChange={(e) => {
                                            setCohortFilter(e.target.value);
                                            applyFilters({ scheduled_course_id: e.target.value });
                                        }}
                                    >
                                        <option value="">Todas las cohortes</option>
                                        {safeCohorts.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <Label className="text-xs">Estatus</Label>
                                    <select
                                        className="mt-1 h-9 w-full rounded-md border border-border bg-background px-2.5 text-xs"
                                        value={statusFilter}
                                        onChange={(e) => {
                                            setStatusFilter(e.target.value);
                                            applyFilters({ status: e.target.value });
                                        }}
                                    >
                                        <option value="">Todos</option>
                                        <option value="pending_student">Pendiente alumno</option>
                                        <option value="ready_to_quote">Listo para cotizar</option>
                                        <option value="address_confirmed">Dirección confirmada</option>
                                        <option value="label_created">Guía generada</option>
                                        <option value="in_transit">En tránsito</option>
                                        <option value="delivered">Entregado</option>
                                    </select>
                                </div>
                                <div className="flex items-end">
                                    <label className="flex h-9 items-center gap-2 text-xs font-medium cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={lateOnly}
                                            onChange={(e) => {
                                                setLateOnly(e.target.checked);
                                                applyFilters({ late_only: e.target.checked });
                                            }}
                                            className="h-4 w-4 rounded border-gray-300"
                                        />
                                        Solo fuera de corte
                                    </label>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Barra de Lote */}
                        {selectedIds.length > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-teal-200 bg-teal-50/70 p-3 text-xs">
                                <span className="font-semibold text-teal-900">
                                    {selectedIds.length} envío(s) seleccionado(s)
                                </span>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="button" size="sm" className="h-8 text-xs" onClick={handleOpenBatchQuote}>
                                        <Calculator className="mr-1 h-3.5 w-3.5" /> Cotizar / Emitir Lote
                                    </Button>
                                    <a
                                        href={`/admin/envios/batch-labels?ids=${selectedIds.join(',')}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex h-8 items-center gap-1 rounded-md border border-border bg-background px-3 text-xs font-medium hover:bg-muted"
                                    >
                                        <FileDown className="h-3.5 w-3.5" /> Descargar Etiquetas ZIP
                                    </a>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="h-8 text-xs"
                                        onClick={() => setPickupModalOpen(true)}
                                    >
                                        <Truck className="mr-1 h-3.5 w-3.5" /> Programar Recolección
                                    </Button>
                                </div>
                            </div>
                        )}

                        {/* Tabla */}
                        <Card>
                            <CardContent className="overflow-x-auto p-0">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-3 w-8">
                                                <input
                                                    type="checkbox"
                                                    checked={homeList.length > 0 && selectedIds.length === homeList.length}
                                                    onChange={(e) =>
                                                        setSelectedIds(e.target.checked ? homeList.map((s) => s.id) : [])
                                                    }
                                                />
                                            </th>
                                            <th className="px-4 py-3 font-semibold">Alumno</th>
                                            <th className="px-4 py-3 font-semibold">Curso / Cohorte</th>
                                            <th className="px-4 py-3 font-semibold">Dirección</th>
                                            <th className="px-4 py-3 font-semibold">Semáforo / Guía</th>
                                            <th className="px-4 py-3 text-right font-semibold">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {homeList.length === 0 ? (
                                            <tr>
                                                <td colSpan={6} className="px-4 py-8 text-center text-muted-foreground">
                                                    No hay envíos a domicilio con los filtros seleccionados.
                                                </td>
                                            </tr>
                                        ) : (
                                            homeList.map((item) => (
                                                <tr key={item.id} className="hover:bg-muted/20">
                                                    <td className="px-3 py-3">
                                                        <input
                                                            type="checkbox"
                                                            checked={selectedIds.includes(item.id)}
                                                            onChange={() => toggleSelectShipment(item.id)}
                                                        />
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <p className="font-semibold text-foreground">{item.student_name}</p>
                                                        <p className="text-[11px] text-muted-foreground">{item.student_email}</p>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <p className="font-medium">{item.course_title}</p>
                                                        <p className="text-[11px] text-muted-foreground">{item.cohort_label}</p>
                                                    </td>
                                                    <td className="px-4 py-3 max-w-[240px]">
                                                        <p className="truncate text-muted-foreground">
                                                            {item.address_summary || 'Sin dirección capturada'}
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3 space-y-1">
                                                        <div className="flex flex-wrap items-center gap-1">
                                                            <Badge variant="outline">{item.status}</Badge>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    router.post(`/admin/envios/${item.id}/toggle-settled`, {}, { preserveScroll: true })
                                                                }
                                                                title="Clic para cambiar estado de liquidación"
                                                            >
                                                                <Badge
                                                                    className={
                                                                        item.payment_settled !== false
                                                                            ? 'bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/25'
                                                                            : 'bg-amber-500/15 text-amber-700 hover:bg-amber-500/25'
                                                                    }
                                                                >
                                                                    {item.payment_settled !== false ? 'Liquidado 100%' : 'Saldo pendiente'}
                                                                </Badge>
                                                            </button>
                                                            <Badge
                                                                className={
                                                                    item.docs_validated
                                                                        ? 'bg-blue-500/15 text-blue-700'
                                                                        : 'bg-neutral-500/15 text-neutral-700'
                                                                }
                                                            >
                                                                {item.docs_validated ? 'Docs OK' : 'Docs Pend.'}
                                                            </Badge>
                                                            {item.is_late_cutoff && (
                                                                <Badge className="bg-amber-500/15 text-amber-700 hover:bg-amber-500/20">
                                                                    <AlertTriangle className="mr-1 h-3 w-3" /> Fuera de corte
                                                                </Badge>
                                                            )}
                                                            {(item.status === 'awaiting_exception_payment' ||
                                                                item.status === 'awaiting_reship_payment') &&
                                                                !item.reship_paid_at && (
                                                                    <Badge className="bg-amber-500/15 text-amber-800">
                                                                        Pago envío pend.
                                                                        {item.reship_charge_amount
                                                                            ? ` ($${Number(item.reship_charge_amount).toFixed(2)})`
                                                                            : ''}
                                                                    </Badge>
                                                                )}
                                                        </div>
                                                        {item.tracking_number && (
                                                            <p className="text-[11px] font-mono text-muted-foreground">
                                                                {item.carrier}: {item.tracking_number}
                                                            </p>
                                                        )}
                                                        {item.pickup_scheduled_date && (
                                                            <p className="text-[11px] text-teal-700">
                                                                Recolección: {item.pickup_scheduled_date}
                                                            </p>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                                        {((Boolean(item.address_summary) &&
                                                            !item.tracking_number &&
                                                            !item.label_url) ||
                                                            item.status === 'ready_to_quote' ||
                                                            item.status === 'address_confirmed') && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="h-7 gap-1 text-xs"
                                                                disabled={item.payment_settled === false}
                                                                title={
                                                                    item.payment_settled === false
                                                                        ? 'Requiere curso 100% liquidado para emitir guía'
                                                                        : 'Cotizar FedEx / DHL / Estafeta'
                                                                }
                                                                onClick={() => openQuoteModal(item)}
                                                            >
                                                                <Calculator className="h-3 w-3" /> Cotizar y Generar Guía
                                                            </Button>
                                                        )}
                                                        {item.status === 'returned_to_origin' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 text-xs border-amber-400 text-amber-800"
                                                                onClick={() => openQuoteModal(item)}
                                                            >
                                                                Habilitar Reenvío (+10%)
                                                            </Button>
                                                        )}
                                                        {(item.tracking_number || item.label_url) && (
                                                            <>
                                                                <a
                                                                    href={`/admin/envios/${item.id}/label`}
                                                                    target="_blank"
                                                                    rel="noreferrer"
                                                                    className="inline-flex h-7 items-center gap-1 rounded-md border border-border bg-background px-2.5 text-xs font-medium hover:bg-muted"
                                                                >
                                                                    <FileDown className="h-3 w-3" /> Descargar Etiqueta PDF
                                                                </a>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 gap-1 text-xs"
                                                                    disabled={syncingId === item.id}
                                                                    onClick={() => handleSyncTracking(item.id)}
                                                                >
                                                                    <RefreshCw
                                                                        className={`h-3 w-3 ${syncingId === item.id ? 'animate-spin' : ''}`}
                                                                    />
                                                                    Sincronizar Rastreo
                                                                </Button>
                                                                {item.status !== 'delivered' &&
                                                                    item.status !== 'returned_to_origin' && (
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-7 text-xs border-amber-400 text-amber-800 hover:bg-amber-50"
                                                                            onClick={() =>
                                                                                router.post(
                                                                                    `/admin/envios/${item.id}/mark-returned`,
                                                                                    {},
                                                                                    { preserveScroll: true },
                                                                                )
                                                                            }
                                                                        >
                                                                            Devuelto a Mérida
                                                                        </Button>
                                                                    )}
                                                            </>
                                                        )}
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 text-xs"
                                                            onClick={() => {
                                                                setGuideShipment(item);
                                                                setGuideForm({
                                                                    carrier: item.carrier ?? '',
                                                                    tracking_number: item.tracking_number ?? '',
                                                                    tracking_url: item.tracking_url ?? '',
                                                                });
                                                            }}
                                                        >
                                                            Guía manual
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            className="h-7 text-xs"
                                                            onClick={() => {
                                                                setModeShipment(item);
                                                                setNewMode(item.delivery_mode);
                                                            }}
                                                        >
                                                            Modalidad
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* TAB 2: ENTREGAS EN UNIVERSIDADES (YUCATÁN) */}
                {activeTab === 'classroom' && (
                    <div className="space-y-4">
                        <Card>
                            <CardContent className="flex flex-wrap items-end justify-between gap-3 p-4">
                                <div className="min-w-[220px]">
                                    <Label className="text-xs">Filtrar por Universidad (Yucatán)</Label>
                                    <select
                                        className="mt-1 h-9 w-full rounded-md border border-border bg-background px-2.5 text-xs"
                                        value={universityFilter}
                                        onChange={(e) => setUniversityFilter(e.target.value)}
                                    >
                                        <option value="">Todas las universidades</option>
                                        {safeUniversities.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.name} ({u.city})
                                            </option>
                                        ))}
                                    </select>
                                    {selectedUni && (
                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                            Punto: {selectedUni.delivery_point || 'Sin definir'} · Horario:{' '}
                                            {selectedUni.delivery_time_window || 'Sin definir'}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {selectedUni && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-9 gap-1.5 text-xs"
                                            onClick={() => {
                                                setEditingUni(selectedUni);
                                                setUniForm({
                                                    delivery_point: selectedUni.delivery_point ?? '',
                                                    delivery_time_window: selectedUni.delivery_time_window ?? '',
                                                    delivery_instructions: selectedUni.delivery_instructions ?? '',
                                                });
                                            }}
                                        >
                                            <Pencil className="h-3.5 w-3.5" /> Editar Punto / Horario
                                        </Button>
                                    )}
                                    <a
                                        href={`/admin/envios/universities/export?format=pdf${universityFilter ? `&university_id=${universityFilter}` : ''}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex h-9 items-center gap-1.5 rounded-md bg-[#002146] px-3 text-xs font-medium text-white hover:opacity-90"
                                    >
                                        <FileDown className="h-3.5 w-3.5" /> Exportar PDF (Firmas)
                                    </a>
                                    <a
                                        href={`/admin/envios/universities/export?format=excel${universityFilter ? `&university_id=${universityFilter}` : ''}`}
                                        className="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-background px-3 text-xs font-medium hover:bg-muted"
                                    >
                                        <FileDown className="h-3.5 w-3.5" /> Exportar Excel
                                    </a>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="overflow-x-auto p-0">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-3 font-semibold">Alumno</th>
                                            <th className="px-4 py-3 font-semibold">Universidad / Curso</th>
                                            <th className="px-4 py-3 font-semibold">Estatus</th>
                                            <th className="px-4 py-3 font-semibold">Nota opcional</th>
                                            <th className="px-4 py-3 text-right font-semibold">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {classroomList.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-4 py-8 text-center text-muted-foreground">
                                                    No hay alumnos programados para entrega en universidades.
                                                </td>
                                            </tr>
                                        ) : (
                                        classroomList.map((item) => {
                                            const delivered =
                                                item.status === 'delivered' ||
                                                item.status === 'classroom_delivered';
                                            return (
                                                <tr key={item.id} className="hover:bg-muted/20">
                                                    <td className="px-4 py-3">
                                                        <p className="font-semibold">{item.student_name}</p>
                                                        <p className="text-[11px] text-muted-foreground">{item.student_email}</p>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <p className="font-medium">{item.course_title}</p>
                                                        <p className="text-[11px] text-muted-foreground">{item.cohort_label}</p>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <Badge variant={delivered ? 'default' : 'secondary'}>
                                                            {delivered ? 'Entregado' : 'Pendiente de entrega'}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {delivered ? (
                                                            <span className="text-muted-foreground">{item.classroom_notes || '—'}</span>
                                                        ) : (
                                                            <Input
                                                                value={classroomNote[item.id] ?? ''}
                                                                onChange={(e) =>
                                                                    setClassroomNote({ ...classroomNote, [item.id]: e.target.value })
                                                                }
                                                                placeholder="Nota (opcional)"
                                                                className="h-8 text-xs max-w-[200px]"
                                                            />
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        {delivered ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-8 gap-1 text-xs"
                                                                onClick={() =>
                                                                    router.post(
                                                                        `/admin/envios/${item.id}/revert-classroom`,
                                                                        {},
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                            >
                                                                <RotateCcw className="h-3.5 w-3.5" /> Revertir
                                                            </Button>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="h-8 gap-1 text-xs bg-teal-600 hover:bg-teal-700 text-white"
                                                                onClick={() =>
                                                                    router.post(
                                                                        `/admin/envios/${item.id}/mark-classroom-delivered`,
                                                                        { notes: classroomNote[item.id] || null },
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                            >
                                                                <CheckCircle2 className="h-3.5 w-3.5" /> Marcar como entregado
                                                            </Button>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                    </div>
                )}

                {/* TAB 3: CATÁLOGO DE KITS / PAQUETES */}
                {activeTab === 'presets' && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-3">
                            <CardTitle className="text-base">Catálogo de Kits / Paquetes</CardTitle>
                            <Button type="button" size="sm" className="gap-1.5" onClick={openCreatePreset}>
                                <Plus className="h-4 w-4" /> Nuevo Kit
                            </Button>
                        </CardHeader>
                        <CardContent className="overflow-x-auto p-0">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-3 font-semibold">Nombre</th>
                                        <th className="px-4 py-3 font-semibold">Peso (g)</th>
                                        <th className="px-4 py-3 font-semibold">Dimensiones (cm)</th>
                                        <th className="px-4 py-3 text-right font-semibold">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {safePresets.length === 0 ? (
                                        <tr>
                                            <td colSpan={4} className="px-4 py-8 text-center text-muted-foreground">
                                                No hay kits registrados.
                                            </td>
                                        </tr>
                                    ) : (
                                        safePresets.map((preset) => (
                                            <tr key={preset.id} className="hover:bg-muted/20">
                                                <td className="px-4 py-3">
                                                    <p className="font-semibold">{preset.name}</p>
                                                    {preset.description && (
                                                        <p className="text-[11px] text-muted-foreground">{preset.description}</p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">{preset.weight_grams} g</td>
                                                <td className="px-4 py-3">
                                                    {preset.length_cm} × {preset.width_cm} × {preset.height_cm} cm
                                                </td>
                                                <td className="px-4 py-3 text-right space-x-1">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="h-7 w-7"
                                                        onClick={() => openEditPreset(preset)}
                                                    >
                                                        <Pencil className="h-3.5 w-3.5" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="h-7 w-7 text-red-500 hover:text-red-600"
                                                        onClick={() =>
                                                            router.delete(`/admin/envios/presets/${preset.id}`, {
                                                                preserveScroll: true,
                                                            })
                                                        }
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Modal Guía Manual */}
            {guideShipment && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
                    <div className="w-full max-w-md rounded-xl border border-border bg-card p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">Registrar Guía Manual</h3>
                            <button type="button" onClick={() => setGuideShipment(null)}>
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <form onSubmit={handleSaveGuide} className="space-y-3">
                            <div>
                                <Label className="text-xs">Paquetería</Label>
                                <Input
                                    required
                                    value={guideForm.carrier}
                                    onChange={(e) => setGuideForm({ ...guideForm, carrier: e.target.value })}
                                    placeholder="Ej. Estafeta, DHL, FedEx"
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Número de guía / rastreo</Label>
                                <Input
                                    required
                                    value={guideForm.tracking_number}
                                    onChange={(e) => setGuideForm({ ...guideForm, tracking_number: e.target.value })}
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">URL de rastreo (opcional)</Label>
                                <Input
                                    value={guideForm.tracking_url}
                                    onChange={(e) => setGuideForm({ ...guideForm, tracking_url: e.target.value })}
                                    placeholder="https://..."
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => setGuideShipment(null)}>
                                    Cancelar
                                </Button>
                                <Button type="submit" size="sm" disabled={savingGuide}>
                                    {savingGuide ? 'Guardando...' : 'Guardar Guía'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Cambiar Modalidad */}
            {modeShipment && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
                    <div className="w-full max-w-sm rounded-xl border border-border bg-card p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">Cambiar Modalidad</h3>
                            <button type="button" onClick={() => setModeShipment(null)}>
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <form onSubmit={handleSaveMode} className="space-y-3">
                            <select
                                className="h-9 w-full rounded-md border border-border bg-background px-2.5 text-xs"
                                value={newMode}
                                onChange={(e) => setNewMode(e.target.value as 'home' | 'classroom' | 'none')}
                            >
                                <option value="home">Envío a domicilio</option>
                                <option value="classroom">Entrega personal en Universidad (Yucatán)</option>
                                <option value="none">Sin material físico</option>
                            </select>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => setModeShipment(null)}>
                                    Cancelar
                                </Button>
                                <Button type="submit" size="sm" disabled={savingMode}>
                                    {savingMode ? 'Guardando...' : 'Actualizar'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal CRUD Preset */}
            {presetModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
                    <div className="w-full max-w-md rounded-xl border border-border bg-card p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">
                                {editingPreset ? 'Editar Kit / Paquete' : 'Nuevo Kit / Paquete'}
                            </h3>
                            <button type="button" onClick={() => setPresetModalOpen(false)}>
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <form onSubmit={handleSavePreset} className="space-y-3">
                            <div>
                                <Label className="text-xs">Nombre del kit</Label>
                                <Input
                                    required
                                    value={presetForm.name}
                                    onChange={(e) => setPresetForm({ ...presetForm, name: e.target.value })}
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Descripción (opcional)</Label>
                                <Input
                                    value={presetForm.description}
                                    onChange={(e) => setPresetForm({ ...presetForm, description: e.target.value })}
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <Label className="text-xs">Peso (gramos)</Label>
                                    <Input
                                        type="number"
                                        required
                                        value={presetForm.weight_grams}
                                        onChange={(e) => setPresetForm({ ...presetForm, weight_grams: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Largo (cm)</Label>
                                    <Input
                                        type="number"
                                        required
                                        value={presetForm.length_cm}
                                        onChange={(e) => setPresetForm({ ...presetForm, length_cm: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Ancho (cm)</Label>
                                    <Input
                                        type="number"
                                        required
                                        value={presetForm.width_cm}
                                        onChange={(e) => setPresetForm({ ...presetForm, width_cm: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Alto (cm)</Label>
                                    <Input
                                        type="number"
                                        required
                                        value={presetForm.height_cm}
                                        onChange={(e) => setPresetForm({ ...presetForm, height_cm: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => setPresetModalOpen(false)}>
                                    Cancelar
                                </Button>
                                <Button type="submit" size="sm" disabled={savingPreset}>
                                    {savingPreset ? 'Guardando...' : 'Guardar'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Dirección Remitente Sapius */}
            {originModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-lg rounded-lg border border-border bg-background p-5 shadow-lg max-h-[90vh] overflow-y-auto">
                        <div className="mb-4 flex items-center justify-between">
                            <h3 className="text-base font-bold">Dirección Remitente Sapius</h3>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => setOriginModalOpen(false)}
                            >
                                <X className="h-4 w-4" />
                            </Button>
                        </div>
                        <form onSubmit={handleSaveOrigin} className="space-y-3">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <Label className="text-xs">Nombre contacto</Label>
                                    <Input
                                        required
                                        value={originForm.name}
                                        onChange={(e) => setOriginForm({ ...originForm, name: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Empresa</Label>
                                    <Input
                                        required
                                        value={originForm.company}
                                        onChange={(e) => setOriginForm({ ...originForm, company: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <Label className="text-xs">Teléfono</Label>
                                    <Input
                                        required
                                        value={originForm.phone}
                                        onChange={(e) => setOriginForm({ ...originForm, phone: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Email</Label>
                                    <Input
                                        type="email"
                                        required
                                        value={originForm.email}
                                        onChange={(e) => setOriginForm({ ...originForm, email: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                            </div>
                            <div>
                                <Label className="text-xs">Calle</Label>
                                <Input
                                    required
                                    value={originForm.street}
                                    onChange={(e) => setOriginForm({ ...originForm, street: e.target.value })}
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div className="grid grid-cols-3 gap-2">
                                <div>
                                    <Label className="text-xs">No. Ext</Label>
                                    <Input
                                        required
                                        value={originForm.ext_number}
                                        onChange={(e) =>
                                            setOriginForm({ ...originForm, ext_number: e.target.value })
                                        }
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">No. Int</Label>
                                    <Input
                                        value={originForm.int_number}
                                        onChange={(e) =>
                                            setOriginForm({ ...originForm, int_number: e.target.value })
                                        }
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Código Postal</Label>
                                    <Input
                                        required
                                        value={originForm.postal_code}
                                        onChange={(e) =>
                                            setOriginForm({ ...originForm, postal_code: e.target.value })
                                        }
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                            </div>
                            <div>
                                <Label className="text-xs">Colonia</Label>
                                <Input
                                    required
                                    value={originForm.neighborhood}
                                    onChange={(e) =>
                                        setOriginForm({ ...originForm, neighborhood: e.target.value })
                                    }
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <Label className="text-xs">Ciudad / Municipio</Label>
                                    <Input
                                        required
                                        value={originForm.city}
                                        onChange={(e) => setOriginForm({ ...originForm, city: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Estado</Label>
                                    <Input
                                        required
                                        value={originForm.state}
                                        onChange={(e) => setOriginForm({ ...originForm, state: e.target.value })}
                                        className="mt-1 h-9 text-xs"
                                    />
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setOriginModalOpen(false)}
                                >
                                    Cancelar
                                </Button>
                                <Button type="submit" size="sm" disabled={savingOrigin}>
                                    {savingOrigin ? 'Guardando...' : 'Guardar Remitente'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Cotizar y Generar Guía */}
            {quoteShipment && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-3xl rounded-lg border border-border bg-background p-5 shadow-lg max-h-[90vh] overflow-y-auto">
                        <div className="mb-4 flex items-center justify-between">
                            <div>
                                <h3 className="text-base font-bold">
                                    Cotizar y Generar Guía — {quoteShipment.student_name}
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    {quoteShipment.address_summary}
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => setQuoteShipment(null)}
                            >
                                <X className="h-4 w-4" />
                            </Button>
                        </div>

                        {quoting && (
                            <div className="flex items-center justify-center gap-2 py-10 text-sm text-muted-foreground">
                                <Loader2 className="h-5 w-5 animate-spin" /> Consultando tarifas en vivo...
                            </div>
                        )}

                        {!quoting && quoteError && (
                            <div className="mb-3 rounded-md border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive">
                                {quoteError}
                            </div>
                        )}

                        {!quoting && quoteWarnings.length > 0 && (
                            <div className="mb-3 space-y-1 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-300">
                                {quoteWarnings.map((w, idx) => (
                                    <p key={idx} className="flex items-center gap-1.5">
                                        <AlertTriangle className="h-3.5 w-3.5 shrink-0" /> {w}
                                    </p>
                                ))}
                            </div>
                        )}

                        {!quoting && !quoteError && quoteRates.length === 0 && (
                            <p className="py-8 text-center text-xs text-muted-foreground">
                                No se encontraron tarifas disponibles para este envío.
                            </p>
                        )}

                        {!quoting && quoteRates.length > 0 && (
                            <div className="overflow-x-auto rounded-md border border-border">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b border-border bg-muted/40 text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 font-semibold">Proveedor</th>
                                            <th className="px-3 py-2 font-semibold">Paquetería</th>
                                            <th className="px-3 py-2 font-semibold">Servicio</th>
                                            <th className="px-3 py-2 font-semibold">Días</th>
                                            <th className="px-3 py-2 font-semibold">Recolección</th>
                                            <th className="px-3 py-2 font-semibold">Total (MXN)</th>
                                            <th className="px-3 py-2 text-right font-semibold">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {quoteRates.map((rate) => (
                                            <tr key={`${rate.provider}-${rate.rate_id}`} className="hover:bg-muted/20">
                                                <td className="px-3 py-2 font-medium capitalize">
                                                    {rate.provider.replace('_', ' ')}
                                                </td>
                                                <td className="px-3 py-2">{rate.carrier_name}</td>
                                                <td className="px-3 py-2">
                                                    <div className="flex flex-wrap items-center gap-1">
                                                        <span>{rate.service_name}</span>
                                                        {rate.is_recommended && (
                                                            <Badge className="bg-emerald-500/15 text-emerald-700">
                                                                Recomendada
                                                            </Badge>
                                                        )}
                                                        {rate.exceeds_cost_cap && (
                                                            <Badge className="bg-amber-500/15 text-amber-800">
                                                                Supera tope $220
                                                            </Badge>
                                                        )}
                                                        {rate.is_slow_delivery && (
                                                            <Badge className="bg-amber-500/15 text-amber-800">
                                                                &gt;5 días
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2">{rate.days ?? '-'}</td>
                                                <td className="px-3 py-2">
                                                    {rate.pickup ? 'Sí' : 'No'}
                                                </td>
                                                <td className="px-3 py-2 font-semibold">
                                                    ${Number(rate.total).toFixed(2)} MXN
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {quoteShipment.status === 'returned_to_origin' ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="h-7 text-xs bg-amber-600 hover:bg-amber-700 text-white"
                                                            onClick={() =>
                                                                router.post(
                                                                    `/admin/envios/${quoteShipment.id}/enable-reship`,
                                                                    { base_cost: Number(rate.total) },
                                                                    {
                                                                        preserveScroll: true,
                                                                        onSuccess: () => setQuoteShipment(null),
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Cobrar Reenvío (+10%)
                                                        </Button>
                                                    ) : (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="h-7 text-xs"
                                                            disabled={emittingRateId !== null}
                                                            onClick={() => handleEmitLabel(rate)}
                                                        >
                                                            {emittingRateId === rate.rate_id
                                                                ? 'Emitiendo...'
                                                                : 'Emitir Guía'}
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </div>
            )}
            {/* Modal Cotizar y Emitir Lote */}
            {batchModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-4xl rounded-lg border border-border bg-background p-5 shadow-lg max-h-[90vh] overflow-y-auto space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">Cotizar y Emitir Lote ({selectedIds.length} envíos)</h3>
                            <Button type="button" size="sm" variant="ghost" onClick={() => setBatchModalOpen(false)}>
                                <X className="h-4 w-4" />
                            </Button>
                        </div>
                        {batchQuoting ? (
                            <div className="flex items-center justify-center gap-2 py-10 text-sm text-muted-foreground">
                                <Loader2 className="h-5 w-5 animate-spin" /> Cotizando lote en FedEx, DHL y Estafeta...
                            </div>
                        ) : (
                            <>
                                <div className="overflow-x-auto rounded-md border border-border">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-border bg-muted/40">
                                            <tr>
                                                <th className="px-3 py-2">Alumno</th>
                                                <th className="px-3 py-2">Estado</th>
                                                <th className="px-3 py-2">Tarifa seleccionada (Precio / Días)</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {batchItems.map((it) => (
                                                <tr key={it.shipment_id}>
                                                    <td className="px-3 py-2 font-medium">{it.student_name}</td>
                                                    <td className="px-3 py-2">
                                                        {it.needs_review ? (
                                                            <Badge className="bg-amber-500/15 text-amber-800">{it.reason || 'Revisar'}</Badge>
                                                        ) : (
                                                            <Badge className="bg-emerald-500/15 text-emerald-700">Recomendada</Badge>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {it.rates?.length > 0 ? (
                                                            <select
                                                                className="h-8 w-full rounded border border-border bg-background px-2 text-xs"
                                                                value={batchSelectedRates[it.shipment_id] ?? ''}
                                                                onChange={(e) =>
                                                                    setBatchSelectedRates({
                                                                        ...batchSelectedRates,
                                                                        [it.shipment_id]: e.target.value,
                                                                    })
                                                                }
                                                            >
                                                                {it.rates.map((r: QuoteRate) => (
                                                                    <option key={r.rate_id} value={r.rate_id}>
                                                                        {r.carrier_name} {r.service_name} — ${Number(r.total).toFixed(2)} MXN ({r.days ?? '?'} días)
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        ) : (
                                                            <span className="text-muted-foreground">{it.reason || 'No elegible'}</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <div className="flex justify-end gap-2">
                                    <Button type="button" variant="outline" size="sm" onClick={() => setBatchModalOpen(false)}>
                                        Cancelar
                                    </Button>
                                    <Button type="button" size="sm" disabled={batchEmitting} onClick={handleEmitBatch}>
                                        {batchEmitting ? 'Emitiendo guías...' : 'Emitir Guías Aprobadas'}
                                    </Button>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            )}

            {/* Modal Programar Recolección */}
            {pickupModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-md rounded-lg border border-border bg-background p-5 shadow-lg space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">Programar Recolección ({selectedIds.length} envíos)</h3>
                            <Button type="button" size="sm" variant="ghost" onClick={() => setPickupModalOpen(false)}>
                                <X className="h-4 w-4" />
                            </Button>
                        </div>
                        <form onSubmit={handleSchedulePickup} className="space-y-3">
                            <div>
                                <Label className="text-xs">Fecha de recolección</Label>
                                <Input
                                    type="date"
                                    required
                                    value={pickupDate}
                                    onChange={(e) => setPickupDate(e.target.value)}
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <Label className="text-xs">Hora inicio</Label>
                                    <Input value={pickupStart} onChange={(e) => setPickupStart(e.target.value)} className="mt-1 h-9 text-xs" />
                                </div>
                                <div>
                                    <Label className="text-xs">Hora fin</Label>
                                    <Input value={pickupEnd} onChange={(e) => setPickupEnd(e.target.value)} className="mt-1 h-9 text-xs" />
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => setPickupModalOpen(false)}>
                                    Cancelar
                                </Button>
                                <Button type="submit" size="sm" disabled={savingPickup}>
                                    {savingPickup ? 'Agendando...' : 'Confirmar Recolección'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Editar Punto / Horario Universidad */}
            {editingUni && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm">
                    <div className="w-full max-w-md rounded-xl border border-border bg-card p-5 shadow-xl space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">
                                Punto y Horario — {editingUni.short_name}
                            </h3>
                            <button type="button" onClick={() => setEditingUni(null)}>
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                setSavingUni(true);
                                router.put(`/admin/envios/universities/${editingUni.id}`, uniForm, {
                                    preserveScroll: true,
                                    onSuccess: () => setEditingUni(null),
                                    onFinish: () => setSavingUni(false),
                                });
                            }}
                            className="space-y-3"
                        >
                            <div>
                                <Label className="text-xs">Punto exacto de entrega</Label>
                                <Input
                                    value={uniForm.delivery_point}
                                    onChange={(e) => setUniForm({ ...uniForm, delivery_point: e.target.value })}
                                    placeholder="Ej. Entrada principal / Explanada"
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Fecha y horario</Label>
                                <Input
                                    value={uniForm.delivery_time_window}
                                    onChange={(e) =>
                                        setUniForm({ ...uniForm, delivery_time_window: e.target.value })
                                    }
                                    placeholder="Ej. Viernes 12:00 pm - 1:30 pm"
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Instrucciones adicionales (opcional)</Label>
                                <Input
                                    value={uniForm.delivery_instructions}
                                    onChange={(e) =>
                                        setUniForm({ ...uniForm, delivery_instructions: e.target.value })
                                    }
                                    placeholder="Ej. Llevar identificación oficial"
                                    className="mt-1 h-9 text-xs"
                                />
                            </div>
                            <div className="flex justify-end gap-2 pt-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setEditingUni(null)}
                                >
                                    Cancelar
                                </Button>
                                <Button type="submit" size="sm" disabled={savingUni}>
                                    {savingUni ? 'Guardando...' : 'Guardar'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </>
    );
}

MaterialDeliveryIndex.layout = (page: React.ReactNode) => (
    <AppLayout breadcrumbs={[{ title: 'Logística y Envíos', href: '/admin/envios' }]}>
        {page}
    </AppLayout>
);
