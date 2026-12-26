import React, { useState, useEffect } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import {
    Package,
    Truck,
    School,
    AlertTriangle,
    CheckCircle2,
    Calendar,
    MapPin,
    Clock,
    CreditCard,
    Lock,
} from 'lucide-react';

declare global {
    interface Window {
        OpenPay: any;
    }
}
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

interface YucatanUniversityInfo {
    id: number;
    name: string;
    short_name: string;
    city: string;
    delivery_point?: string | null;
    planned_delivery_at?: string | null;
    delivery_time_window?: string | null;
    delivery_instructions?: string | null;
}

interface StudentShipment {
    id: number;
    course_title: string;
    cohort_label?: string;
    round_title?: string | null;
    confirmation_deadline?: string | null;
    planned_shipping_date?: string | null;
    tracking_available_date?: string | null;
    planned_classroom_date?: string | null;
    classroom_time_window?: string | null;
    classroom_location?: string | null;
    allowed_delivery_modes: 'both' | 'home_only' | 'classroom_only';
    delivery_mode: 'home' | 'classroom' | 'none';
    status: string;
    is_late_cutoff: boolean;
    payment_settled?: boolean;
    docs_validated?: boolean;
    disclaimer_accepted?: boolean;
    university_name?: string | null;
    is_yucatan_local?: boolean;
    is_local_exception_shipping?: boolean;
    yucatan_university?: YucatanUniversityInfo | null;
    shipment_number?: number;
    requires_shipping_payment?: boolean;
    shipping_payment_amount?: number | null;
    shipping_paid?: boolean;
    carrier?: string | null;
    tracking_number?: string | null;
    tracking_url?: string | null;
    address?: MexicanAddress | null;
}

interface Props {
    shipments: StudentShipment[];
    savedAddress?: MexicanAddress | null;
    openpay?: {
        merchantId?: string;
        publicKey?: string;
        sandbox?: boolean;
    };
}

const SHIPMENT_STATUS_LABELS: Record<string, string> = {
    pending_confirmation: 'Pendiente de confirmación',
    confirmed: 'Confirmado',
    awaiting_reship_payment: 'Pendiente pago de reenvío',
    awaiting_exception_payment: 'Pendiente pago de envío',
    awaiting_shipping_payment: 'Pendiente pago de envío',
    ready_for_label: 'Listo para generar guía',
    label_created: 'Guía generada',
    in_transit: 'En tránsito',
    out_for_delivery: 'En reparto',
    delivered: 'Entregado',
    classroom_pending: 'Entrega en aula pendiente',
    classroom_delivered: 'Entregado en aula',
    returned_to_origin: 'Devuelto al remitente',
    cancelled: 'Cancelado',
};

export default function StudentMaterialDeliveryIndex({ shipments = [], savedAddress = null, openpay }: Props) {
    const pageProps = usePage<{ flash?: { success?: string; error?: string }; errors?: Record<string, string> }>().props;
    const flash = pageProps.flash;
    const validationErrors = pageProps.errors || {};
    const safeShipments: StudentShipment[] = Array.isArray(shipments) ? shipments : [];
    const needsShippingPayment = safeShipments.some(
        (s) => s.requires_shipping_payment && Number(s.shipping_payment_amount || 0) > 0,
    );

    const [payingShipmentId, setPayingShipmentId] = useState<number | null>(null);
    const [cardHolder, setCardHolder] = useState('');
    const [cardNumber, setCardNumber] = useState('');
    const [cardMonth, setCardMonth] = useState('');
    const [cardYear, setCardYear] = useState('');
    const [cardCvv, setCardCvv] = useState('');
    const [isTokenizing, setIsTokenizing] = useState(false);
    const [paymentError, setPaymentError] = useState<string | null>(null);
    const [deviceSessionId, setDeviceSessionId] = useState('');
    const [openpayReady, setOpenpayReady] = useState(false);

    useEffect(() => {
        if (!needsShippingPayment || !openpay?.merchantId || !openpay?.publicKey) {
            return;
        }

        const initOpenPay = () => {
            if (window.OpenPay) {
                window.OpenPay.setId(openpay.merchantId);
                window.OpenPay.setApiKey(openpay.publicKey);
                window.OpenPay.setSandboxMode(Boolean(openpay.sandbox));
                if (window.OpenPay.deviceData) {
                    setDeviceSessionId(window.OpenPay.deviceData.setup());
                }
                setOpenpayReady(true);
            }
        };

        const loadScript = (src: string) =>
            new Promise<void>((resolve, reject) => {
                if (document.querySelector(`script[src="${src}"]`)) {
                    resolve();
                    return;
                }
                const script = document.createElement('script');
                script.src = src;
                script.async = true;
                script.onload = () => resolve();
                script.onerror = () => reject(new Error(`No se pudo cargar ${src}`));
                document.head.appendChild(script);
            });

        if (window.OpenPay && window.OpenPay.deviceData) {
            initOpenPay();
        } else {
            loadScript('https://openpay.s3.amazonaws.com/openpay.v1.min.js')
                .then(() => loadScript('https://openpay.s3.amazonaws.com/openpay-data.v1.min.js'))
                .then(() => initOpenPay())
                .catch(() => {
                    setPaymentError('No se pudo cargar el módulo de pago seguro de OpenPay. Recarga la página.');
                });
        }
    }, [needsShippingPayment, openpay?.merchantId, openpay?.publicKey, openpay?.sandbox]);

    const handlePayShipping = (e: React.FormEvent, shipmentId: number) => {
        e.preventDefault();
        setPaymentError(null);
        if (!openpayReady || !window.OpenPay) {
            setPaymentError('El módulo de pago aún está cargando. Espera un momento e intenta de nuevo.');
            return;
        }
        const cleanCard = cardNumber.replace(/\s+/g, '');
        if (!cardHolder.trim() || !cleanCard || !cardMonth.trim() || !cardYear.trim() || !cardCvv.trim()) {
            setPaymentError('Por favor completa todos los datos de tu tarjeta.');
            return;
        }
        setIsTokenizing(true);
        window.OpenPay.token.create(
            {
                card_number: cleanCard,
                holder_name: cardHolder.trim(),
                expiration_year: cardYear.trim().slice(-2),
                expiration_month: cardMonth.trim().padStart(2, '0'),
                cvv2: cardCvv.trim(),
            },
            (response: any) => {
                router.post(
                    `/alumno/envios/${shipmentId}/pay-shipping`,
                    {
                        token_id: response.data.id,
                        device_session_id: deviceSessionId,
                    },
                    {
                        preserveScroll: true,
                        onFinish: () => setIsTokenizing(false),
                        onSuccess: () => {
                            setPayingShipmentId(null);
                            setCardNumber('');
                            setCardCvv('');
                        },
                        onError: (errs) => {
                            const firstErr = Object.values(errs)[0] as string | undefined;
                            setPaymentError(firstErr || 'Ocurrió un error al procesar el pago.');
                        },
                    },
                );
            },
            (errResponse: any) => {
                setIsTokenizing(false);
                setPaymentError(
                    errResponse?.data?.description || 'Datos de tarjeta inválidos. Verifica e intenta de nuevo.',
                );
            },
        );
    };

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
    const [disclaimerAccepted, setDisclaimerAccepted] = useState<Record<number, boolean>>(() => {
        const init: Record<number, boolean> = {};
        safeShipments.forEach((s) => {
            init[s.id] = Boolean(s.disclaimer_accepted);
        });
        return init;
    });
    const [exceptionOpen, setExceptionOpen] = useState<Record<number, boolean>>({});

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

        const url =
            shipment.is_yucatan_local && exceptionOpen[shipment.id]
                ? `/alumno/envios/${shipment.id}/request-local-exception`
                : `/alumno/envios/${shipment.id}/confirm`;

        router.post(
            url,
            {
                delivery_mode: mode,
                disclaimer_accepted: mode === 'home' ? Boolean(disclaimerAccepted[shipment.id]) : true,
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

            <div className="w-full space-y-6 p-4 sm:p-6 lg:p-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Mis Envíos de Material</h1>
                    <p className="text-sm text-muted-foreground">
                        Confirma tu modalidad de entrega y dirección para recibir tu material didáctico.
                    </p>
                </div>

                {flash?.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                        {flash.error}
                    </div>
                )}
                {Object.keys(validationErrors).length > 0 && (
                    <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                        {Object.values(validationErrors)[0]}
                    </div>
                )}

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
                                                {SHIPMENT_STATUS_LABELS[shipment.status] || shipment.status}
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
                                            {shipment.tracking_available_date && (
                                                <div className="flex items-center gap-1.5">
                                                    <CheckCircle2 className="h-3.5 w-3.5 text-blue-600" />
                                                    <span>Rastreo disponible: {shipment.tracking_available_date}</span>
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

                                        {shipment.is_yucatan_local && !exceptionOpen[shipment.id] && !shipment.is_local_exception_shipping ? (
                                            <div className="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/60 p-4 text-xs">
                                                <div className="flex items-start gap-2.5">
                                                    <School className="h-5 w-5 text-indigo-600 shrink-0 mt-0.5" />
                                                    <div className="space-y-1">
                                                        <p className="font-semibold text-indigo-950">
                                                            Entrega personal en tu Universidad ({shipment.yucatan_university?.short_name || shipment.university_name})
                                                        </p>
                                                        {shipment.yucatan_university?.delivery_point && (
                                                            <p className="text-indigo-900">
                                                                Punto: <strong>{shipment.yucatan_university.delivery_point}</strong>
                                                            </p>
                                                        )}
                                                        {shipment.yucatan_university?.delivery_time_window && (
                                                            <p className="text-indigo-900">
                                                                Horario: <strong>{shipment.yucatan_university.delivery_time_window}</strong>
                                                            </p>
                                                        )}
                                                        {shipment.yucatan_university?.delivery_instructions && (
                                                            <p className="text-indigo-800">{shipment.yucatan_university.delivery_instructions}</p>
                                                        )}
                                                    </div>
                                                </div>
                                                {editable && (
                                                    <div className="pt-1">
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setExceptionOpen({ ...exceptionOpen, [shipment.id]: true });
                                                                setSelectedModes({ ...selectedModes, [shipment.id]: 'home' });
                                                            }}
                                                            className="text-xs font-semibold text-indigo-700 underline hover:text-indigo-900"
                                                        >
                                                            ¿Resides actualmente fuera de Yucatán / municipio lejano y necesitas envío a domicilio (con costo)?
                                                        </button>
                                                    </div>
                                                )}
                                            </div>
                                        ) : null}

                                        {shipment.requires_shipping_payment && (
                                            <div className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-xs space-y-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <p className="font-semibold text-amber-900">
                                                            {shipment.shipment_number && shipment.shipment_number > 1
                                                                ? 'Paquete devuelto a Mérida — Reenvío pendiente de pago'
                                                                : 'Envío excepcional pendiente de pago'}
                                                        </p>
                                                        <p className="text-amber-800 mt-0.5">
                                                            {shipment.shipping_payment_amount
                                                                ? `Cargo por envío de material: $${Number(shipment.shipping_payment_amount).toFixed(2)} MXN`
                                                                : 'Tu solicitud está en cotización; en breve aparecerá el monto para cubrir tu envío.'}
                                                        </p>
                                                    </div>
                                                    {shipment.shipping_payment_amount &&
                                                        Number(shipment.shipping_payment_amount) > 0 && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="h-8 gap-1.5 bg-amber-600 hover:bg-amber-700 text-white text-xs"
                                                                onClick={() => {
                                                                    setPaymentError(null);
                                                                    setPayingShipmentId(
                                                                        payingShipmentId === shipment.id ? null : shipment.id,
                                                                    );
                                                                }}
                                                            >
                                                                <CreditCard className="h-3.5 w-3.5" />
                                                                {payingShipmentId === shipment.id
                                                                    ? 'Ocultar formulario'
                                                                    : `Pagar $${Number(shipment.shipping_payment_amount).toFixed(2)} MXN`}
                                                            </Button>
                                                        )}
                                                </div>

                                                {payingShipmentId === shipment.id && (
                                                    <form
                                                        onSubmit={(e) => handlePayShipping(e, shipment.id)}
                                                        className="space-y-3 rounded-md border border-amber-200 bg-white p-3"
                                                    >
                                                        {paymentError && (
                                                            <p className="rounded bg-red-50 p-2 text-xs text-red-700 border border-red-200">
                                                                {paymentError}
                                                            </p>
                                                        )}
                                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                            <div>
                                                                <Label className="text-[11px]">Titular de la tarjeta</Label>
                                                                <Input
                                                                    required
                                                                    value={cardHolder}
                                                                    onChange={(e) => setCardHolder(e.target.value)}
                                                                    placeholder="Como aparece en la tarjeta"
                                                                    className="mt-1 h-8 text-xs"
                                                                />
                                                            </div>
                                                            <div>
                                                                <Label className="text-[11px]">Número de tarjeta</Label>
                                                                <Input
                                                                    required
                                                                    inputMode="numeric"
                                                                    maxLength={19}
                                                                    value={cardNumber}
                                                                    onChange={(e) => setCardNumber(e.target.value)}
                                                                    placeholder="0000 0000 0000 0000"
                                                                    className="mt-1 h-8 text-xs"
                                                                />
                                                            </div>
                                                        </div>
                                                        <div className="grid grid-cols-3 gap-2">
                                                            <div>
                                                                <Label className="text-[11px]">Mes (MM)</Label>
                                                                <Input
                                                                    required
                                                                    maxLength={2}
                                                                    value={cardMonth}
                                                                    onChange={(e) => setCardMonth(e.target.value)}
                                                                    placeholder="08"
                                                                    className="mt-1 h-8 text-xs"
                                                                />
                                                            </div>
                                                            <div>
                                                                <Label className="text-[11px]">Año (AA)</Label>
                                                                <Input
                                                                    required
                                                                    maxLength={2}
                                                                    value={cardYear}
                                                                    onChange={(e) => setCardYear(e.target.value)}
                                                                    placeholder="28"
                                                                    className="mt-1 h-8 text-xs"
                                                                />
                                                            </div>
                                                            <div>
                                                                <Label className="text-[11px]">CVV</Label>
                                                                <Input
                                                                    required
                                                                    maxLength={4}
                                                                    type="password"
                                                                    value={cardCvv}
                                                                    onChange={(e) => setCardCvv(e.target.value)}
                                                                    placeholder="123"
                                                                    className="mt-1 h-8 text-xs"
                                                                />
                                                            </div>
                                                        </div>
                                                        <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                                            <span className="inline-flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                                                <Lock className="h-3 w-3" /> Pago seguro con Openpay
                                                            </span>
                                                            <Button
                                                                type="submit"
                                                                size="sm"
                                                                disabled={isTokenizing}
                                                                className="h-8 bg-teal-600 hover:bg-teal-700 text-white text-xs"
                                                            >
                                                                {isTokenizing
                                                                    ? 'Procesando...'
                                                                    : `Confirmar pago $${Number(shipment.shipping_payment_amount).toFixed(2)} MXN`}
                                                            </Button>
                                                        </div>
                                                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-blue-200/80 bg-[#EEF2FF] px-3 py-2 text-[11px] text-[#1E40AF]">
                                                            <div className="flex items-center gap-2">
                                                                <img src="/img/checkout/openpay.png" alt="Openpay" className="h-5 w-auto object-contain" />
                                                                <img src="/img/checkout/security.png" alt="Seguridad 256 bits" className="h-5 w-auto object-contain" />
                                                            </div>
                                                            <span className="flex-1 min-w-[200px]">
                                                                Tus pagos se realizan de forma segura con encriptación de 256 bits a través de <strong>Openpay</strong>. Al confirmar el pago aceptas los{' '}
                                                                <a href="/terms/conditions" target="_blank" rel="noopener noreferrer" className="font-semibold underline">
                                                                    Términos y Condiciones
                                                                </a>{' '}
                                                                y autorizas a Openpay para procesar la transacción.
                                                            </span>
                                                        </div>
                                                    </form>
                                                )}
                                            </div>
                                        )}

                                        {(!shipment.is_yucatan_local || exceptionOpen[shipment.id] || shipment.is_local_exception_shipping) && editable ? (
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
                                                                Entrega personal en Universidad (Yucatán)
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
                                                        <div className="sm:col-span-2 pt-2">
                                                            <label className="flex items-start gap-2 text-xs text-foreground cursor-pointer">
                                                                <input
                                                                    type="checkbox"
                                                                    required
                                                                    checked={Boolean(disclaimerAccepted[shipment.id])}
                                                                    onChange={(e) =>
                                                                        setDisclaimerAccepted({
                                                                            ...disclaimerAccepted,
                                                                            [shipment.id]: e.target.checked,
                                                                        })
                                                                    }
                                                                    className="mt-0.5 h-4 w-4 rounded border-border"
                                                                />
                                                                <span>
                                                                    Entiendo que debo estar pendiente del rastreo de mi guía; después de 2 intentos fallidos de entrega el paquete regresará al remitente en Mérida y cualquier reenvío correrá por mi cuenta.
                                                                </span>
                                                            </label>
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
                                        ) : (!shipment.is_yucatan_local || shipment.is_local_exception_shipping) ? (
                                            <div className="flex items-start gap-3 rounded-lg border border-emerald-200 bg-emerald-50/60 p-4 text-xs">
                                                <CheckCircle2 className="h-5 w-5 text-emerald-600 shrink-0" />
                                                <div className="space-y-1">
                                                    <p className="font-semibold text-emerald-900">
                                                        {shipment.status === 'classroom_delivered'
                                                            ? 'Material entregado en tu Universidad'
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
                                        ) : null}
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
