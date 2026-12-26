import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    ArrowLeft,
    Calendar,
    Clock,
    Lock,
    Maximize2,
    Minimize2,
    Radio,
    UserCheck,
    Video,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

interface ZoomRoomProps {
    zoomClass: {
        id: number;
        title: string;
        description: string | null;
        scheduled_at_iso: string | null;
        scheduled_date_formatted: string | null;
        scheduled_time_formatted: string | null;
        ends_time_formatted: string | null;
        duration_minutes: number;
        status: 'scheduled' | 'live' | 'ended' | 'cancelled';
        is_joinable: boolean;
        course_title: string;
        cohort_identifier: string;
        instructor_name: string;
        module_title?: string | null;
        lesson_title?: string | null;
        lesson_id?: number | null;
        scheduled_id: number;
    };
    viewerRole: 'alumno' | 'instructor' | 'admin';
    sdkConfigured: boolean;
    embedUrl: string;
    backUrl: string;
}

export default function ZoomRoom({
    zoomClass,
    sdkConfigured,
    embedUrl,
    backUrl,
}: ZoomRoomProps) {
    const [connected, setConnected] = useState(false);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const frameContainerRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        const onFullscreenChange = () => {
            setIsFullscreen(Boolean(document.fullscreenElement));
        };
        document.addEventListener('fullscreenchange', onFullscreenChange);
        return () => document.removeEventListener('fullscreenchange', onFullscreenChange);
    }, []);

    const handleToggleFullscreen = () => {
        if (document.fullscreenElement) {
            document.exitFullscreen().catch(() => {});
        } else if (frameContainerRef.current?.requestFullscreen) {
            frameContainerRef.current.requestFullscreen().catch(() => {});
        }
    };

    return (
        <>
            <Head title={`Clase en Vivo: ${zoomClass.title}`} />

            <div className="w-full space-y-4 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button asChild variant="ghost" size="sm" className="-ml-2 text-neutral-600">
                        <Link href={backUrl}>
                            <ArrowLeft className="mr-1.5 h-4 w-4" /> Volver al curso
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline" className="border-blue-200 bg-blue-50 text-blue-700">
                            {zoomClass.cohort_identifier}
                        </Badge>
                        {zoomClass.status === 'live' ? (
                            <Badge className="animate-pulse bg-red-600 text-white">
                                <Radio className="mr-1 h-3 w-3" /> EN VIVO
                            </Badge>
                        ) : zoomClass.status === 'cancelled' ? (
                            <Badge variant="destructive">Cancelada</Badge>
                        ) : (
                            <Badge variant="secondary">
                                {zoomClass.status === 'ended' ? 'Finalizada' : 'Programada'}
                            </Badge>
                        )}
                        {connected && (
                            <Button type="button" size="sm" variant="outline" onClick={handleToggleFullscreen}>
                                <Maximize2 className="mr-1.5 h-3.5 w-3.5" /> Pantalla completa
                            </Button>
                        )}
                    </div>
                </div>

                <Card className="overflow-hidden border-neutral-200/80 shadow-sm dark:border-neutral-800">
                    <CardHeader className="border-b bg-gradient-to-r from-slate-900 via-indigo-950 to-blue-950 py-4 text-white">
                        <div className="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p className="text-xs font-semibold tracking-wider text-blue-200 uppercase">
                                    {zoomClass.course_title}
                                </p>
                                <CardTitle className="mt-0.5 text-lg font-bold text-white sm:text-xl">
                                    {zoomClass.title}
                                </CardTitle>
                                <CardDescription className="mt-1 flex flex-wrap items-center gap-3 text-xs text-blue-100/80">
                                    <span className="flex items-center gap-1">
                                        <Calendar className="h-3.5 w-3.5" /> {zoomClass.scheduled_date_formatted}
                                    </span>
                                    <span className="flex items-center gap-1">
                                        <Clock className="h-3.5 w-3.5" /> {zoomClass.scheduled_time_formatted} -{' '}
                                        {zoomClass.ends_time_formatted} ({zoomClass.duration_minutes} min)
                                    </span>
                                    <span>Instructor: {zoomClass.instructor_name}</span>
                                </CardDescription>
                            </div>
                            <div className="flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-xs text-blue-100">
                                <UserCheck className="h-4 w-4 text-emerald-400" />
                                <span>Ingreso identificado con tu cuenta Sapius</span>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-0">
                        {!connected ? (
                            <div className="flex flex-col items-center justify-center bg-neutral-50/70 p-10 text-center dark:bg-neutral-900/50">
                                <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-blue-100 text-blue-600">
                                    <Video className="h-8 w-8" />
                                </div>
                                <h3 className="text-lg font-bold text-neutral-900 dark:text-neutral-100">
                                    {zoomClass.is_joinable
                                        ? 'Clase en vivo lista dentro de Sapius'
                                        : zoomClass.status === 'scheduled'
                                          ? 'Clase programada próximamente'
                                          : zoomClass.status === 'cancelled'
                                            ? 'Clase cancelada'
                                            : 'Clase finalizada'}
                                </h3>
                                <p className="mt-1 max-w-md text-xs text-neutral-500">
                                    {zoomClass.is_joinable
                                        ? 'Al hacer clic en el botón, la reunión de Zoom se abrirá aquí mismo sin salir de Sapius y aparecerás con tu nombre completo y correo oficial.'
                                        : zoomClass.status === 'scheduled'
                                          ? 'La sala se habilitará 15 minutos antes del inicio de la clase.'
                                          : zoomClass.status === 'cancelled'
                                            ? 'Esta sesión fue cancelada por el instructor.'
                                            : 'Esta sesión ya concluyó.'}
                                </p>

                                {zoomClass.is_joinable && !sdkConfigured && (
                                    <div className="mt-4 max-w-md rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs text-amber-800">
                                        La sala embebida de Zoom no está configurada en este momento (faltan credenciales del Meeting SDK). Contacta a soporte.
                                    </div>
                                )}

                                {zoomClass.description && (
                                    <p className="mt-3 max-w-lg rounded-lg border bg-white p-3 text-xs text-neutral-600 shadow-xs dark:border-neutral-800 dark:bg-neutral-800 dark:text-neutral-300">
                                        {zoomClass.description}
                                    </p>
                                )}

                                <div className="mt-6">
                                    {zoomClass.is_joinable ? (
                                        <Button
                                            type="button"
                                            size="lg"
                                            disabled={!sdkConfigured}
                                            onClick={() => setConnected(true)}
                                            className="bg-blue-600 px-8 font-semibold text-white hover:bg-blue-700"
                                        >
                                            <Video className="mr-2 h-4 w-4" /> Unirse a la Clase en Vivo aquí
                                        </Button>
                                    ) : (
                                        <Button type="button" disabled variant="outline">
                                            <Lock className="mr-2 h-4 w-4" /> Sesión no disponible
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ) : (
                            <div
                                ref={frameContainerRef}
                                className={`relative w-full bg-slate-950 ${
                                    isFullscreen ? 'flex h-screen w-screen flex-col' : ''
                                }`}
                            >
                                {isFullscreen && (
                                    <button
                                        type="button"
                                        onClick={handleToggleFullscreen}
                                        className="absolute top-3 right-3 z-50 inline-flex items-center gap-1.5 rounded-lg border border-white/20 bg-slate-900/85 px-3 py-1.5 text-xs font-medium text-white backdrop-blur-sm hover:bg-slate-800"
                                    >
                                        <Minimize2 className="h-3.5 w-3.5" /> Salir de pantalla completa
                                    </button>
                                )}
                                <iframe
                                    src={embedUrl}
                                    title={`Sala Zoom: ${zoomClass.title}`}
                                    className={
                                        isFullscreen
                                            ? 'h-full w-full flex-1 border-0'
                                            : 'h-[75vh] min-h-[420px] w-full border-0 md:min-h-[640px]'
                                    }
                                    allow="camera; microphone; fullscreen; display-capture; autoplay; clipboard-read; clipboard-write"
                                    allowFullScreen
                                />
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ZoomRoom.layout = (page: React.ReactNode) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Clases en Vivo', href: '#' },
            { title: 'Sala Zoom', href: '#' },
        ]}
    >
        {page}
    </AppLayout>
);
