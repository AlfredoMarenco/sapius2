import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    Package,
    Truck,
    School,
    AlertTriangle,
    CheckCircle2,
    Calendar,
    MapPin,
    Clock,
} from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface MexicanAddress {
    recipient_name?: string;
    phone?: string;
    street?: string;
    exterior_number?: string;
    interior_number?: string;
    neighborhood?: string;
    postal_code?: string;
    city?: string;
    state?: string;
    references?: string;
}

interface StudentShipment {
    id: number;
    course_title: string;
    cohort_label?: string;
    round_title?: string | null;
    confirmation_deadline?: string | null;
    planned_shipping_date?: string | null;
    planned_classroom_date?: string | null;
    classroom_time_window?: string | null;
    classroom_location?: string | null;
    allowed_delivery_modes: 'both' | 'home_only' | 'classroom_only';
    delivery_mode: 'home' | 'classroom' | 'none';
    status: string;
    is_late_cutoff: boolean;
    carrier?: string | null;
    tracking_number?: string | null;
    tracking_url?: string | null;
    address?: MexicanAddress | null;
}

interface Props {
    shipments: StudentShipment[];
    savedAddress?: MexicanAddress | null;
}

export default function StudentMaterialDeliveryIndex({ shipments = [], savedAddress = null }: Props) {
    const safeShipments: StudentShipment[] = Array.isArray(shipments) ? shipments : [];

    const [selectedModes, setSelectedModes] = useState<Record<number, 'home' | 'classroom'>>(() => {
        const init: Record<number, 'home' | 'classroom'> = {};
        safeShipments.forEach((s) => {
            if (s.allowed_delivery_modes === 'classroom_only') init[s.id] = 'classroom';
            else if (s.allowed_delivery_modes === 'home_only') init[s.id] = 'home';
            else init[s.id] = s.delivery_mode === 'classroom' ? 'classroom' : 'home';
        });
        return init;
    });

    const [addresses, setAddresses] = useState<Record<number, MexicanAddress>>(() => {
        const init: Record<number, MexicanAddress> = {};
        safeShipments.forEach((s) => {
            init[s.id] = {
                recipient_name: s.address?.recipient_name ?? savedAddress?.recipient_name ?? '',
                phone: s.address?.phone ?? savedAddress?.phone ?? '',
                street: s.address?.street ?? savedAddress?.street ?? '',
                exterior_number: s.address?.exterior_number ?? savedAddress?.exterior_number ?? '',
                interior_number: s.address?.interior_number ?? savedAddress?.interior_number ?? '',
                neighborhood: s.address?.neighborhood ?? savedAddress?.neighborhood ?? '',
                postal_code: s.address?.postal_code ?? savedAddress?.postal_code ?? '',
                city: s.address?.city ?? savedAddress?.city ?? '',
                state: s.address?.state ?? savedAddress?.state ?? '',
                references: s.address?.references ?? savedAddress?.references ?? '',
            };
        });
        return init;
    });

    const [submittingId, setSubmittingId] = useState<number | null>(null);

    const isEditable = (shipment: StudentShipment) =>
        !shipment.tracking_number &&
        !['label_created', 'in_transit', 'delivered', 'classroom_delivered', 'cancelled'].includes(
            shipment.status,
        );

    const handleConfirm = (e: React.FormEvent, shipment: StudentShipment) => {
        e.preventDefault();
        setSubmittingId(shipment.id);
        const mode = selectedModes[shipment.id] || 'home';
        const addr = addresses[shipment.id] || {};

        router.post(
            `/alumno/envios/${shipment.id}/confirm`,
            {
                delivery_mode: mode,
                ...(mode === 'home' ? addr : {}),
            },
            {
                preserveScroll: true,
                onFinish: () => setSubmittingId(null),
            },
        );
    };

    const updateAddressField = (shipmentId: number, field: keyof MexicanAddress, value: string) => {
        setAddresses((prev) => ({
            ...prev,
            [shipmentId]: {
                ...(prev[shipmentId] || {}),
                [field]: value,
            },
        }));
    };

    return (
        <>
            <Head title="Mis Envíos de Material" />

            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Mis Envíos de Material</h1>
                    <p className="text-sm text-muted-foreground">
                        Confirma tu modalidad de entrega y dirección para recibir tu material didáctico.
                    </p>
                </div>

                {safeShipments.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-12 text-center">
                            <Package className="h-10 w-10 text-muted-foreground mb-3" />
                            <p className="text-sm font-medium">No tienes envíos de material programados por el momento.</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-6">
                        {safeShipments.map((shipment) => {
                            const editable = isEditable(shipment);
                            const mode = selectedModes[shipment.id] || 'home';
                            const addr = addresses[shipment.id] || {};

                            return (
                                <Card key={shipment.id} className="overflow-hidden">
                                    <CardHeader className="bg-muted/30 pb-4">
                                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                            <div>
                                                <CardTitle className="text-base">{shipment.course_title}</CardTitle>
                                                <CardDescription className="text-xs">
                                                    {shipment.cohort_label}
                                                    {shipment.round_title ? ` · ${shipment.round_title}` : ''}
                                                </CardDescription>
                                            </div>
                                            <Badge variant={editable ? 'secondary' : 'default'}>
                                                {shipment.status}
                                            </Badge>
                                        </div>

                                        <div className="mt-3 grid grid-cols-1 gap-2 text-xs text-muted-foreground sm:grid-cols-3">
                                            {shipment.confirmation_deadline && (
                                                <div className="flex items-center gap-1.5">
                                                    <Clock className="h-3.5 w-3.5 text-amber-600" />
                                                    <span>Límite: {shipment.confirmation_deadline}</span>
                                                </div>
                                            )}
                                            {shipment.planned_shipping_date && (
                                                <div className="flex items-center gap-1.5">
                                                    <Truck className="h-3.5 w-3.5 text-teal-600" />
                                                    <span>Envío previsto: {shipment.planned_shipping_date}</span>
                                                </div>
                                            )}
                                            {shipment.planned_classroom_date && (
                                                <div className="flex items-center gap-1.5">
                                                    <Calendar className="h-3.5 w-3.5 text-indigo-600" />
                                                    <span>
                                                        Aula: {shipment.planned_classroom_date}{' '}
                                                        {shipment.classroom_time_window ? `(${shipment.classroom_time_window})` : ''}
                                                    </span>
                                                </div>
                                            )}
                                        </div>
                                        {shipment.classroom_location && (
                                            <div className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <MapPin className="h-3.5 w-3.5 text-indigo-600" />
                                                <span>Sede: {shipment.classroom_location}</span>
                                            </div>
                                        )}
                                    </CardHeader>

                                    <CardContent className="p-5 space-y-4">
                                        {shipment.is_late_cutoff && (
                                            <div className="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                                                <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600 mt-0.5" />
                                                <div>
                                                    <p className="font-semibold">Fuera de corte / Envío extemporáneo</p>
                                                    <p className="mt-0.5">
                                                        Tu confirmación se realizó después de la fecha límite de la ronda. Tu fecha estimada de envío se reprogramará.
                                                    </p>
                                                </div>
                                            </div>
                                        )}

                                        {editable ? (
                                            <form onSubmit={(e) => handleConfirm(e, shipment)} className="space-y-4">
                                                <div className="space-y-2">
                                                    <Label className="text-xs font-semibold">Modalidad de entrega</Label>
                                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                        {shipment.allowed_delivery_modes !== 'classroom_only' && (
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setSelectedModes({ ...selectedModes, [shipment.id]: 'home' })
                                                                }
                                                                className={`flex items-center gap-2 rounded-lg border p-3 text-left text-xs font-medium transition-colors ${
                                                                    mode === 'home'
                                                                        ? 'border-teal-600 bg-teal-50 text-teal-800'
                                                                        : 'border-border hover:bg-muted/40'
                                                                }`}
                                                            >
                                                                <Truck className="h-4 w-4" />
                                                                Envío a domicilio
                                                            </button>
                                                        )}
                                                        {shipment.allowed_delivery_modes !== 'home_only' && (
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setSelectedModes({ ...selectedModes, [shipment.id]: 'classroom' })
                                                                }
                                                                className={`flex items-center gap-2 rounded-lg border p-3 text-left text-xs font-medium transition-colors ${
                                                                    mode === 'classroom'
                                                                        ? 'border-indigo-600 bg-indigo-50 text-indigo-800'
                                                                        : 'border-border hover:bg-muted/40'
                                                                }`}
                                                            >
                                                                <School className="h-4 w-4" />
                                                                Entrega presencial en aula física
                                                            </button>
                                                        )}
                                                    </div>
                                                </div>

                                                {mode === 'home' && (
                                                    <div className="grid grid-cols-1 gap-3 rounded-lg border border-border bg-muted/20 p-4 sm:grid-cols-2">
                                                        <div>
                                                            <Label className="text-xs">Nombre quien recibe *</Label>
                                                            <Input
                                                                required
                                                                value={addr.recipient_name || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'recipient_name', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div>
                                                            <Label className="text-xs">Teléfono de contacto *</Label>
                                                            <Input
                                                                required
                                                                value={addr.phone || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'phone', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div>
                                                            <Label className="text-xs">Calle *</Label>
                                                            <Input
                                                                required
                                                                value={addr.street || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'street', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div className="grid grid-cols-2 gap-2">
                                                            <div>
                                                                <Label className="text-xs">No. Exterior *</Label>
                                                                <Input
                                                                    required
                                                                    value={addr.exterior_number || ''}
                                                                    onChange={(e) =>
                                                                        updateAddressField(shipment.id, 'exterior_number', e.target.value)
                                                                    }
                                                                    className="mt-1 h-9 text-xs"
                                                                />
                                                            </div>
                                                            <div>
                                                                <Label className="text-xs">No. Interior</Label>
                                                                <Input
                                                                    value={addr.interior_number || ''}
                                                                    onChange={(e) =>
                                                                        updateAddressField(shipment.id, 'interior_number', e.target.value)
                                                                    }
                                                                    className="mt-1 h-9 text-xs"
                                                                />
                                                            </div>
                                                        </div>
                                                        <div>
                                                            <Label className="text-xs">Colonia *</Label>
                                                            <Input
                                                                required
                                                                value={addr.neighborhood || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'neighborhood', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div>
                                                            <Label className="text-xs">Código Postal *</Label>
                                                            <Input
                                                                required
                                                                maxLength={5}
                                                                value={addr.postal_code || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'postal_code', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div>
                                                            <Label className="text-xs">Ciudad / Municipio *</Label>
                                                            <Input
                                                                required
                                                                value={addr.city || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'city', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div>
                                                            <Label className="text-xs">Estado *</Label>
                                                            <Input
                                                                required
                                                                value={addr.state || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'state', e.target.value)
                                                                }
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                        <div className="sm:col-span-2">
                                                            <Label className="text-xs">Referencias (opcional)</Label>
                                                            <Input
                                                                value={addr.references || ''}
                                                                onChange={(e) =>
                                                                    updateAddressField(shipment.id, 'references', e.target.value)
                                                                }
                                                                placeholder="Color de fachada, entre calles..."
                                                                className="mt-1 h-9 text-xs"
                                                            />
                                                        </div>
                                                    </div>
                                                )}

                                                <div className="flex justify-end">
                                                    <Button
                                                        type="submit"
                                                        disabled={submittingId === shipment.id}
                                                        className="bg-teal-600 hover:bg-teal-700 text-white"
                                                    >
                                                        {submittingId === shipment.id
                                                            ? 'Confirmando...'
                                                            : 'Confirmar Entrega'}
                                                    </Button>
                                                </div>
                                            </form>
                                        ) : (
                                            <div className="flex items-start gap-3 rounded-lg border border-emerald-200 bg-emerald-50/60 p-4 text-xs">
                                                <CheckCircle2 className="h-5 w-5 text-emerald-600 shrink-0" />
                                                <div className="space-y-1">
                                                    <p className="font-semibold text-emerald-900">
                                                        {shipment.status === 'classroom_delivered'
                                                            ? 'Material entregado en aula física'
                                                            : `Estatus: ${shipment.status}`}
                                                    </p>
                                                    {shipment.carrier && (
                                                        <p className="text-emerald-800">
                                                            Paquetería: <strong>{shipment.carrier}</strong>
                                                        </p>
                                                    )}
                                                    {shipment.tracking_number && (
                                                        <p className="font-mono text-emerald-800">
                                                            Guía: {shipment.tracking_number}
                                                        </p>
                                                    )}
                                                    {shipment.tracking_url && (
                                                        <a
                                                            href={shipment.tracking_url}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-block font-semibold text-teal-700 underline"
                                                        >
                                                            Rastrear envío
                                                        </a>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>
        </>
    );
}

StudentMaterialDeliveryIndex.layout = (page: React.ReactNode) => (
    <AppLayout breadcrumbs={[{ title: 'Mis Envíos', href: '/alumno/envios' }]}>
        {page}
    </AppLayout>
);
