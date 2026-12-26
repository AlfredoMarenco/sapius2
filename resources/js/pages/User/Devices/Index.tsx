import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    CreditCard,
    Download,
    ExternalLink,
    Laptop,
    Lock,
    RefreshCw,
    ShieldCheck,
    Smartphone,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { AppsSummary, DeviceAddonOption, StudentDeviceItem } from '@/components/student/AppsPromoShowcase';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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

declare global {
    interface Window {
        OpenPay: any;
    }
}

interface SlotOrderItem {
    id: number;
    platform: string;
    slots_added: number;
    amount: number;
    currency: string;
    status: string;
    order_reference: string;
    paid_at?: string | null;
    created_at?: string | null;
}

interface DevicesPageProps {
    summary: AppsSummary;
    orders: SlotOrderItem[];
    openpay?: {
        merchantId?: string;
        publicKey?: string;
        sandbox?: boolean;
    };
}

function formatMxn(amount: number): string {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
        minimumFractionDigits: 2,
    }).format(amount);
}

function orderTargetLabel(platform: string): string {
    if (platform === 'windows') return '+1 Equipo Windows';
    if (platform === 'android') return '+1 Dispositivo Android';
    if (platform === 'bundle') return 'Pack Multi-Dispositivo';
    return platform;
}

export default function DevicesIndex({ summary, orders = [], openpay }: DevicesPageProps) {
    const { flash } = usePage<{ flash?: { success?: string; error?: string } }>().props;
    const [replaceTarget, setReplaceTarget] = useState<StudentDeviceItem | null>(null);
    const [isReplacing, setIsReplacing] = useState(false);

    const [selectedAddon, setSelectedAddon] = useState<DeviceAddonOption | null>(null);
    const [cardHolder, setCardHolder] = useState('');
    const [cardNumber, setCardNumber] = useState('');
    const [cardMonth, setCardMonth] = useState('');
    const [cardYear, setCardYear] = useState('');
    const [cardCvv, setCardCvv] = useState('');
    const [isTokenizing, setIsTokenizing] = useState(false);
    const [paymentError, setPaymentError] = useState<string | null>(null);
    const [deviceSessionId, setDeviceSessionId] = useState('');
    const [openpayReady, setOpenpayReady] = useState(false);

    const needsOpenPay = summary.addons.length > 0;

    useEffect(() => {
        if (!needsOpenPay || !openpay?.merchantId || !openpay?.publicKey) {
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
    }, [needsOpenPay, openpay?.merchantId, openpay?.publicKey, openpay?.sandbox]);

    const handleConfirmReplace = () => {
        if (!replaceTarget) return;
        setIsReplacing(true);
        router.post(
            `/alumno/dispositivos/${replaceTarget.id}/reemplazar`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setIsReplacing(false);
                    setReplaceTarget(null);
                },
            },
        );
    };

    const handlePurchaseAddon = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedAddon) return;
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
                    '/alumno/dispositivos/comprar-cupo',
                    {
                        target: selectedAddon.target,
                        token_id: response.data.id,
                        device_session_id: deviceSessionId,
                    },
                    {
                        preserveScroll: true,
                        onFinish: () => setIsTokenizing(false),
                        onSuccess: () => {
                            setSelectedAddon(null);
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

    const win = summary.platforms.windows;
    const and = summary.platforms.android;
    const winDownload = summary.downloads.windows;
    const andDownload = summary.downloads.android;

    const renderPlatformDevices = (
        label: string,
        icon: React.ReactNode,
        platformData: typeof win,
        accentClass: string,
    ) => (
        <Card className="border-slate-200 dark:border-slate-800">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                        <div className={`flex h-9 w-9 items-center justify-center rounded-lg text-white ${accentClass}`}>
                            {icon}
                        </div>
                        <div>
                            <CardTitle className="text-base">{label}</CardTitle>
                            <CardDescription className="text-xs">
                                {summary.has_license
                                    ? `${platformData.used_slots} de ${platformData.allowed_slots} cupo(s) ocupado(s) · Tope máx. ${platformData.max_slots}`
                                    : 'Requiere un curso aprobado para activar licencia'}
                            </CardDescription>
                        </div>
                    </div>
                    <Badge variant="outline">
                        {platformData.used_slots}/{platformData.allowed_slots}
                    </Badge>
                </div>
            </CardHeader>
            <CardContent className="space-y-3">
                {platformData.devices.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-xs text-slate-500 dark:border-slate-800">
                        Aún no has vinculado ningún dispositivo en esta plataforma.
                    </div>
                ) : (
                    platformData.devices.map((device) => (
                        <div
                            key={device.id}
                            className="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-900/40"
                        >
                            <div className="space-y-0.5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="text-sm font-semibold text-slate-900 dark:text-white">
                                        {device.device_name}
                                    </p>
                                    <Badge variant="secondary" className="text-[10px]">
                                        Activo
                                    </Badge>
                                </div>
                                <p className="font-mono text-[11px] text-slate-500">
                                    ID: {device.masked_identifier}
                                    {device.app_version ? ` · v${device.app_version}` : ''}
                                </p>
                                {device.last_active_label && (
                                    <p className="text-[11px] text-slate-400">
                                        Último acceso: {device.last_active_label}
                                    </p>
                                )}
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={!platformData.can_replace_now}
                                onClick={() => setReplaceTarget(device)}
                            >
                                <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                Reemplazar
                            </Button>
                        </div>
                    ))
                )}

                {!platformData.can_replace_now && platformData.next_replace_date && (
                    <p className="flex items-center gap-1.5 text-[11px] text-amber-700 dark:text-amber-400">
                        <Clock className="h-3.5 w-3.5" />
                        Próximo reemplazo gratuito disponible el {platformData.next_replace_date}.
                    </p>
                )}
            </CardContent>
        </Card>
    );

    return (
        <>
            <Head title="Apps y Mis Dispositivos" />

            <div className="w-full space-y-6 p-6">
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
                {/* Hero Header */}
                <div className="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#101E33] via-slate-900 to-indigo-950 p-6 text-white shadow-lg sm:p-8">
                    <div className="relative z-10 max-w-3xl space-y-2.5">
                        <div className="flex flex-wrap gap-2">
                            <Badge className="border-none bg-[#FF6B52] text-white">
                                <Sparkles className="mr-1 h-3 w-3" /> Apps Oficiales Sapius
                            </Badge>
                            <Badge variant="secondary" className="border-none bg-white/10 text-blue-100">
                                <ShieldCheck className="mr-1 h-3 w-3" /> Sesión única simultánea
                            </Badge>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            Apps Oficiales y Mis Dispositivos
                        </h1>
                        <p className="text-sm leading-relaxed text-slate-300">
                            Cada alumno con curso aprobado incluye licencia para <strong>1 equipo Windows</strong> y{' '}
                            <strong>1 dispositivo Android</strong>. Si necesitas otro equipo autorizado en la misma plataforma, puedes adquirir un cupo adicional aquí.
                            Sin importar cuántos equipos autorices, <strong>solo puedes mantener 1 sesión abierta a la vez</strong>.
                        </p>
                    </div>
                </div>

                {!summary.has_license && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" />
                        <div>
                            <p className="font-semibold">Licencia aún no activada</p>
                            <p className="text-xs opacity-90">
                                Necesitas contar con al menos un curso aprobado para vincular las aplicaciones de escritorio y móvil a tu cuenta.
                            </p>
                        </div>
                    </div>
                )}

                {/* Official Downloads */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    <Card className="border-slate-200 dark:border-slate-800">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Laptop className="h-5 w-5 text-blue-600" />
                                Sapius Escritorio (Windows)
                            </CardTitle>
                            <CardDescription>
                                Versión {winDownload.version} · {winDownload.store_ready ? 'Publicada en Microsoft Store' : 'Instalador oficial verificado'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-wrap items-center gap-3">
                            {winDownload.primary_url ? (
                                <Button asChild className="bg-blue-600 text-white hover:bg-blue-700">
                                    <a href={winDownload.primary_url} target="_blank" rel="noopener noreferrer">
                                        <Download className="mr-1.5 h-4 w-4" />
                                        {winDownload.store_ready
                                            ? 'Descargar desde Microsoft Store'
                                            : `Descargar instalador v${winDownload.version}`}
                                    </a>
                                </Button>
                            ) : (
                                <Button disabled variant="outline">
                                    Próximamente en Microsoft Store
                                </Button>
                            )}
                            {winDownload.store_ready && winDownload.direct_url && (
                                <Button asChild variant="outline" size="sm">
                                    <a href={winDownload.direct_url} target="_blank" rel="noopener noreferrer">
                                        Instalador directo <ExternalLink className="ml-1 h-3.5 w-3.5" />
                                    </a>
                                </Button>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border-slate-200 dark:border-slate-800">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Smartphone className="h-5 w-5 text-emerald-600" />
                                Sapius Móvil (Android)
                            </CardTitle>
                            <CardDescription>
                                Versión {andDownload.version} · {andDownload.store_ready ? 'Disponible en Google Play' : 'En proceso de publicación en Google Play'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-2">
                                <p className="text-xs text-slate-600 dark:text-slate-300">
                                    {andDownload.store_ready
                                        ? 'Abre Google Play desde tu celular o escanea el código QR para instalar.'
                                        : 'En cuanto Google Play apruebe la app, podrás descargarla directamente desde aquí o escaneando el QR.'}
                                </p>
                                {andDownload.store_ready && andDownload.store_url ? (
                                    <Button asChild className="bg-emerald-600 text-white hover:bg-emerald-700">
                                        <a href={andDownload.store_url} target="_blank" rel="noopener noreferrer">
                                            Abrir en Google Play <ExternalLink className="ml-1.5 h-3.5 w-3.5" />
                                        </a>
                                    </Button>
                                ) : (
                                    <Badge variant="secondary" className="bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                                        Próximamente en Google Play Store
                                    </Badge>
                                )}
                            </div>
                            {andDownload.qr_svg && (
                                <div className="flex shrink-0 flex-col items-center rounded-xl border border-slate-200 bg-white p-2 dark:border-slate-700">
                                    <div
                                        className="h-24 w-24 [&>svg]:h-full [&>svg]:w-full"
                                        dangerouslySetInnerHTML={{ __html: andDownload.qr_svg }}
                                    />
                                    <span className="mt-1 text-[10px] font-medium text-slate-500">QR Google Play</span>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Registered Devices */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    {renderPlatformDevices('Equipos Windows autorizados', <Laptop className="h-4 w-4" />, win, 'bg-blue-600')}
                    {renderPlatformDevices('Dispositivos Android autorizados', <Smartphone className="h-4 w-4" />, and, 'bg-emerald-600')}
                </div>

                {/* Extra Slot Add-ons (Web only) */}
                {summary.has_license && summary.addons.length > 0 && (
                    <section className="space-y-4">
                        <div>
                            <h2 className="text-xl font-bold tracking-tight text-slate-900 dark:text-white">
                                ¿Necesitas otro dispositivo autorizado?
                            </h2>
                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                Amplía tus cupos registrados (máximo {win.max_slots} Windows y {and.max_slots} Android por cuenta). Recuerda que el uso continúa siendo de 1 sesión activa a la vez.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            {summary.addons.map((addon) => (
                                <Card
                                    key={addon.target}
                                    className={`flex flex-col justify-between border-2 transition-colors ${
                                        addon.target === 'bundle'
                                            ? 'border-[#FF6B52]/70 bg-orange-50/30 dark:bg-orange-950/10'
                                            : 'border-slate-200 dark:border-slate-800'
                                    }`}
                                >
                                    <CardHeader className="pb-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <CardTitle className="text-base">{addon.label}</CardTitle>
                                            {addon.target === 'bundle' && (
                                                <Badge className="bg-[#FF6B52] text-white">Ahorro</Badge>
                                            )}
                                        </div>
                                        <CardDescription className="text-xs">{addon.description}</CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="text-2xl font-extrabold text-slate-900 dark:text-white">
                                            {formatMxn(addon.price)}{' '}
                                            <span className="text-xs font-medium text-slate-500">{addon.currency}</span>
                                        </div>
                                        <Button
                                            type="button"
                                            className="w-full bg-[#101E33] text-white hover:bg-[#1a2e4a]"
                                            onClick={() => {
                                                setPaymentError(null);
                                                setSelectedAddon(addon);
                                            }}
                                        >
                                            <CreditCard className="mr-1.5 h-4 w-4" /> Adquirir cupo adicional
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </section>
                )}

                {summary.has_license && !win.can_buy_extra && !and.can_buy_extra && (
                    <div className="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-sm text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/20 dark:text-emerald-200">
                        <CheckCircle2 className="h-5 w-5 shrink-0" />
                        <span>
                            Ya cuentas con el máximo de dispositivos autorizados en ambas plataformas ({win.allowed_slots} Windows y {and.allowed_slots} Android).
                        </span>
                    </div>
                )}

                {summary.has_license && summary.addons.length === 0 && (win.can_buy_extra || and.can_buy_extra) && (
                    <div className="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-300">
                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-slate-500" />
                        <div>
                            <p className="font-semibold text-slate-900 dark:text-white">
                                Cupos adicionales disponibles próximamente
                            </p>
                            <p className="text-xs text-slate-600 dark:text-slate-400">
                                Tu cuenta puede autorizar hasta {win.max_slots} equipos Windows y {and.max_slots} dispositivos Android (1 sesión activa a la vez). La compra de cupos extra se habilitará en cuanto administración asigne los precios vigentes o puedes solicitar asistencia a soporte.
                            </p>
                        </div>
                    </div>
                )}

                {/* Order History */}
                {orders.length > 0 && (
                    <Card className="border-slate-200 dark:border-slate-800">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Historial de licencias adicionales</CardTitle>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b text-slate-500">
                                        <th className="py-2 pr-4">Referencia</th>
                                        <th className="py-2 pr-4">Complemento</th>
                                        <th className="py-2 pr-4">Monto</th>
                                        <th className="py-2 pr-4">Estado</th>
                                        <th className="py-2">Fecha</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {orders.map((order) => (
                                        <tr key={order.id} className="border-b last:border-0">
                                            <td className="py-2.5 pr-4 font-mono">{order.order_reference}</td>
                                            <td className="py-2.5 pr-4">{orderTargetLabel(order.platform)}</td>
                                            <td className="py-2.5 pr-4 font-semibold">{formatMxn(order.amount)}</td>
                                            <td className="py-2.5 pr-4">
                                                <Badge
                                                    variant="secondary"
                                                    className={
                                                        order.status === 'completed'
                                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300'
                                                            : order.status === 'failed'
                                                              ? 'bg-rose-100 text-rose-800'
                                                              : 'bg-amber-100 text-amber-800'
                                                    }
                                                >
                                                    {order.status === 'completed'
                                                        ? 'Aprobado'
                                                        : order.status === 'failed'
                                                          ? 'Fallido'
                                                          : 'Pendiente'}
                                                </Badge>
                                            </td>
                                            <td className="py-2.5 text-slate-500">{order.paid_at || order.created_at}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Replace Device Confirmation Dialog */}
            <Dialog open={Boolean(replaceTarget)} onOpenChange={(open) => !open && setReplaceTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>¿Reemplazar este dispositivo?</DialogTitle>
                        <DialogDescription>
                            Se desvinculará <strong>{replaceTarget?.device_name}</strong> ({replaceTarget?.masked_identifier}) y se cerrará su sesión actual.
                            Después podrás iniciar sesión en tu nuevo equipo. Este cambio tiene una espera de{' '}
                            {summary.self_replace_cooldown_days} días en esta plataforma.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setReplaceTarget(null)} disabled={isReplacing}>
                            Cancelar
                        </Button>
                        <Button type="button" variant="destructive" onClick={handleConfirmReplace} disabled={isReplacing}>
                            {isReplacing ? 'Desvinculando...' : 'Sí, reemplazar equipo'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* OpenPay Extra Slot Payment Dialog */}
            <Dialog
                open={Boolean(selectedAddon)}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelectedAddon(null);
                        setPaymentError(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Lock className="h-4 w-4 text-emerald-600" />
                            {selectedAddon?.label}
                        </DialogTitle>
                        <DialogDescription>
                            Pago seguro procesado por OpenPay · Total:{' '}
                            <strong>{selectedAddon ? formatMxn(selectedAddon.price) : ''} MXN</strong>
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handlePurchaseAddon} className="space-y-4">
                        <div>
                            <Label htmlFor="slot_card_holder" className="text-xs">Nombre del titular</Label>
                            <Input
                                id="slot_card_holder"
                                value={cardHolder}
                                onChange={(e) => setCardHolder(e.target.value)}
                                placeholder="Como aparece en la tarjeta"
                                className="mt-1"
                                required
                            />
                        </div>
                        <div>
                            <Label htmlFor="slot_card_number" className="text-xs">Número de tarjeta</Label>
                            <Input
                                id="slot_card_number"
                                inputMode="numeric"
                                maxLength={19}
                                value={cardNumber}
                                onChange={(e) => setCardNumber(e.target.value)}
                                placeholder="0000 0000 0000 0000"
                                className="mt-1 font-mono"
                                required
                            />
                        </div>
                        <div className="grid grid-cols-3 gap-3">
                            <div>
                                <Label htmlFor="slot_card_month" className="text-xs">Mes (MM)</Label>
                                <Input
                                    id="slot_card_month"
                                    value={cardMonth}
                                    onChange={(e) => setCardMonth(e.target.value)}
                                    placeholder="08"
                                    maxLength={2}
                                    className="mt-1 font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="slot_card_year" className="text-xs">Año (AA)</Label>
                                <Input
                                    id="slot_card_year"
                                    value={cardYear}
                                    onChange={(e) => setCardYear(e.target.value)}
                                    placeholder="28"
                                    maxLength={4}
                                    className="mt-1 font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="slot_card_cvv" className="text-xs">CVV</Label>
                                <Input
                                    id="slot_card_cvv"
                                    type="password"
                                    inputMode="numeric"
                                    value={cardCvv}
                                    onChange={(e) => setCardCvv(e.target.value)}
                                    placeholder="•••"
                                    maxLength={4}
                                    className="mt-1 font-mono"
                                    required
                                />
                            </div>
                        </div>

                        {paymentError && (
                            <p className="rounded-lg border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-700">
                                {paymentError}
                            </p>
                        )}

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setSelectedAddon(null)}
                                disabled={isTokenizing}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                className="bg-[#FF6B52] text-white hover:bg-[#e55a42]"
                                disabled={isTokenizing}
                            >
                                {isTokenizing
                                    ? 'Procesando...'
                                    : `Pagar ${selectedAddon ? formatMxn(selectedAddon.price) : ''}`}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

DevicesIndex.layout = {
    breadcrumbs: [{ title: 'Apps y Mis Dispositivos', href: '/alumno/dispositivos' }],
};
