import { Link } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Download,
    ExternalLink,
    Laptop,
    ShieldCheck,
    Smartphone,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export interface StudentDeviceItem {
    id: number;
    platform: string;
    device_name: string;
    masked_identifier: string;
    app_version?: string | null;
    last_active_at?: string | null;
    last_active_label?: string | null;
}

export interface PlatformLicenseSummary {
    platform: string;
    used_slots: number;
    allowed_slots: number;
    base_slots: number;
    extra_slots: number;
    max_slots: number;
    can_buy_extra: boolean;
    can_replace_now: boolean;
    next_replace_date: string | null;
    devices: StudentDeviceItem[];
}

export interface DeviceAddonOption {
    target: 'windows' | 'android' | 'bundle';
    label: string;
    description: string;
    price: number;
    currency: string;
}

export interface AppsSummary {
    has_license: boolean;
    has_approved_enrollment: boolean;
    is_demo_unlimited: boolean;
    show_dashboard_promo: boolean;
    all_platforms_linked: boolean;
    has_unpriced_extra_capacity?: boolean;
    self_replace_cooldown_days: number;
    downloads: {
        windows: {
            version: string;
            store_ready: boolean;
            store_url: string;
            direct_url: string;
            primary_url: string;
        };
        android: {
            version: string;
            store_ready: boolean;
            store_url: string;
            qr_svg: string | null;
        };
    };
    platforms: {
        windows: PlatformLicenseSummary;
        android: PlatformLicenseSummary;
    };
    addons: DeviceAddonOption[];
}

interface AppsPromoShowcaseProps {
    summary?: AppsSummary | null;
}

export function AppsPromoShowcase({ summary }: AppsPromoShowcaseProps) {
    const [expandedWhenLinked, setExpandedWhenLinked] = useState(false);

    if (!summary || !summary.show_dashboard_promo) {
        return null;
    }

    const win = summary.platforms.windows;
    const and = summary.platforms.android;
    const winDownload = summary.downloads.windows;
    const andDownload = summary.downloads.android;

    const isCompact = summary.all_platforms_linked && !expandedWhenLinked;

    if (isCompact) {
        return (
            <div className="flex flex-col gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/70 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-emerald-900/50 dark:bg-emerald-950/20">
                <div className="flex items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-sm">
                        <CheckCircle2 className="h-5 w-5" />
                    </div>
                    <div>
                        <p className="text-sm font-bold text-emerald-950 dark:text-emerald-100">
                            Tus apps oficiales están vinculadas
                        </p>
                        <p className="text-xs text-emerald-800/80 dark:text-emerald-300/80">
                            Windows ({win.used_slots}/{win.allowed_slots}) · Android ({and.used_slots}/{and.allowed_slots}) · 1 sesión activa a la vez
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setExpandedWhenLinked(true)}
                        className="text-emerald-900 hover:bg-emerald-100 dark:text-emerald-200 dark:hover:bg-emerald-900/40"
                    >
                        Ver descargas <ChevronDown className="ml-1 h-4 w-4" />
                    </Button>
                    <Button asChild size="sm" className="bg-[#101E33] text-white hover:bg-[#1a2e4a]">
                        <Link href="/alumno/dispositivos">Administrar dispositivos</Link>
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <section className="relative overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-950">
            <div className="border-b border-slate-100 bg-gradient-to-r from-[#101E33] via-slate-900 to-indigo-950 px-6 py-5 text-white dark:border-slate-800">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge className="border-none bg-[#FF6B52] text-white hover:bg-[#FF6B52]">
                                <Sparkles className="mr-1 h-3 w-3" /> Incluido con tu curso
                            </Badge>
                            <Badge variant="secondary" className="border-none bg-white/10 text-blue-100">
                                <ShieldCheck className="mr-1 h-3 w-3" /> 1 sesión activa a la vez
                            </Badge>
                        </div>
                        <h2 className="text-xl font-bold tracking-tight sm:text-2xl">
                            Estudia desde tu PC y tu celular
                        </h2>
                        <p className="max-w-2xl text-xs text-slate-300 sm:text-sm">
                            {summary.has_license
                                ? 'Tu cuenta ya incluye licencia para 1 equipo Windows y 1 dispositivo Android. Descarga las apps oficiales y continúa tu preparación donde quieras.'
                                : 'Al aprobar tu inscripción se activa automáticamente tu licencia para 1 equipo Windows y 1 dispositivo Android.'}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {summary.all_platforms_linked && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => setExpandedWhenLinked(false)}
                                className="text-white hover:bg-white/10"
                            >
                                Compactar <ChevronUp className="ml-1 h-4 w-4" />
                            </Button>
                        )}
                        <Button
                            asChild
                            size="sm"
                            variant="secondary"
                            className="bg-white text-[#101E33] hover:bg-slate-100"
                        >
                            <Link href="/alumno/dispositivos">Gestionar o agregar cupos</Link>
                        </Button>
                    </div>
                </div>
            </div>

            <div className="grid grid-cols-1 gap-5 p-6 lg:grid-cols-2">
                {/* Windows Card */}
                <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-5 transition-colors hover:border-blue-300 dark:border-slate-800 dark:bg-slate-900/50">
                    <div className="space-y-3">
                        <div className="flex items-start justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm">
                                    <Laptop className="h-5 w-5" />
                                </div>
                                <div>
                                    <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                        Sapius Escritorio (Windows)
                                    </h3>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        Versión {winDownload.version} · {winDownload.store_ready ? 'Microsoft Store' : 'Instalador oficial'}
                                    </p>
                                </div>
                            </div>
                            <Badge
                                variant="outline"
                                className={
                                    summary.has_license
                                        ? 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900 dark:bg-blue-950/50 dark:text-blue-300'
                                        : 'border-slate-300 text-slate-600 dark:text-slate-400'
                                }
                            >
                                {summary.has_license
                                    ? `${win.used_slots}/${win.allowed_slots} PC`
                                    : 'Requiere curso'}
                            </Badge>
                        </div>

                        <ul className="space-y-1.5 text-xs text-slate-600 dark:text-slate-300">
                            <li>• Simuladores y exámenes en entorno enfocado sin distracciones.</li>
                            <li>• PDFs interactivos, videos protegidos y actualizaciones automáticas.</li>
                        </ul>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        {winDownload.primary_url ? (
                            <Button asChild className="bg-blue-600 text-white hover:bg-blue-700">
                                <a href={winDownload.primary_url} target="_blank" rel="noopener noreferrer">
                                    <Download className="mr-1.5 h-4 w-4" />
                                    {winDownload.store_ready
                                        ? 'Obtener en Microsoft Store'
                                        : `Descargar para Windows (v${winDownload.version})`}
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
                    </div>
                </div>

                {/* Android Card */}
                <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-5 transition-colors hover:border-emerald-300 dark:border-slate-800 dark:bg-slate-900/50">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-3">
                            <div className="flex items-start gap-3">
                                <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-sm">
                                    <Smartphone className="h-5 w-5" />
                                </div>
                                <div>
                                    <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                        Sapius Móvil (Android)
                                    </h3>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        Versión {andDownload.version} · {andDownload.store_ready ? 'Google Play Store' : 'Próximamente en Google Play'}
                                    </p>
                                </div>
                            </div>

                            <Badge
                                variant="outline"
                                className={
                                    summary.has_license
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-300'
                                        : 'border-slate-300 text-slate-600 dark:text-slate-400'
                                }
                            >
                                {summary.has_license
                                    ? `${and.used_slots}/${and.allowed_slots} móvil`
                                    : 'Requiere curso'}
                            </Badge>

                            <ul className="space-y-1.5 text-xs text-slate-600 dark:text-slate-300">
                                <li>• Estudia lecciones, materiales y evaluaciones desde tu celular.</li>
                                <li>• Escanea el código QR con tu teléfono para abrir la tienda.</li>
                            </ul>
                        </div>

                        {andDownload.qr_svg && (
                            <div className="flex shrink-0 flex-col items-center rounded-xl border border-slate-200 bg-white p-2 shadow-sm dark:border-slate-700">
                                <div
                                    className="h-24 w-24 [&>svg]:h-full [&>svg]:w-full"
                                    dangerouslySetInnerHTML={{ __html: andDownload.qr_svg }}
                                />
                                <span className="mt-1 text-[10px] font-medium text-slate-500">
                                    Escanea con Android
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        {andDownload.store_ready && andDownload.store_url ? (
                            <Button asChild className="bg-emerald-600 text-white hover:bg-emerald-700">
                                <a href={andDownload.store_url} target="_blank" rel="noopener noreferrer">
                                    <Smartphone className="mr-1.5 h-4 w-4" /> Disponible en Google Play
                                </a>
                            </Button>
                        ) : (
                            <Button asChild variant="outline" className="border-emerald-300 text-emerald-800 hover:bg-emerald-50 dark:border-emerald-800 dark:text-emerald-300">
                                <Link href="/alumno/dispositivos">
                                    <Smartphone className="mr-1.5 h-4 w-4" /> Ver ficha y estado en Google Play
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </section>
    );
}
