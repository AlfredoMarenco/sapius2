import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, ArrowRight, Clock, Laptop, Smartphone } from 'lucide-react';
import type { AppsSummary } from '@/components/student/AppsPromoShowcase';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

interface ApprovedProps {
    enrollment: {
        id: number;
        course_title: string;
        reference: string;
        status?: string;
        payment_type?: string;
        payment_label?: string;
        installments?: number;
        is_msi?: boolean;
        date: string;
    };
    appsSummary?: AppsSummary | null;
}

export default function Approved({ enrollment, appsSummary }: ApprovedProps) {
    const isApproved = enrollment.status === 'si';

    return (
        <>
            <Head title={isApproved ? '¡Pago Aprobado!' : '¡Inscripción Registrada!'} />

            <div className="py-16 px-4 max-w-xl mx-auto">
                <Card className="text-center border-neutral-200/80 dark:border-neutral-800 shadow-xl overflow-hidden">
                    <div className="p-8 bg-emerald-50 dark:bg-emerald-950/30 flex flex-col items-center justify-center border-b border-emerald-100 dark:border-emerald-900/30">
                        <div className="w-16 h-16 rounded-full bg-emerald-500 text-white flex items-center justify-center mb-3 shadow-lg shadow-emerald-500/20">
                            <CheckCircle2 className="w-10 h-10" />
                        </div>
                        <h1 className="text-2xl font-bold text-emerald-900 dark:text-emerald-100">
                            {isApproved ? '¡Inscripción Exitosa!' : '¡Inscripción Registrada!'}
                        </h1>
                        <p className="text-sm text-emerald-700 dark:text-emerald-300 mt-1">
                            {isApproved
                                ? 'Tu pago ha sido confirmado y tu acceso ha sido habilitado.'
                                : 'Tu pago fue registrado y tu inscripción está en proceso de validación. Recibirás un correo en cuanto tu acceso sea habilitado.'}
                        </p>
                    </div>

                    <CardContent className="p-6 space-y-4 text-left">
                        <div className="space-y-2 text-sm">
                            <div className="flex justify-between py-1.5 border-b border-neutral-100 dark:border-neutral-800">
                                <span className="text-neutral-500">Curso:</span>
                                <span className="font-semibold text-neutral-800 dark:text-neutral-200">{enrollment.course_title}</span>
                            </div>
                            <div className="flex justify-between py-1.5 border-b border-neutral-100 dark:border-neutral-800">
                                <span className="text-neutral-500">Número de Referencia:</span>
                                <span className="font-mono text-xs text-neutral-700 dark:text-neutral-300">{enrollment.reference}</span>
                            </div>
                            <div className="flex justify-between items-center py-1.5 border-b border-neutral-100 dark:border-neutral-800">
                                <span className="text-neutral-500">Estado:</span>
                                {isApproved ? (
                                    <Badge className="bg-emerald-600 text-white">Aprobado</Badge>
                                ) : (
                                    <Badge variant="secondary" className="bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 gap-1">
                                        <Clock className="w-3 h-3" /> En validación
                                    </Badge>
                                )}
                            </div>
                            <div className="flex justify-between py-1.5 border-b border-neutral-100 dark:border-neutral-800">
                                <span className="text-neutral-500">Fecha y Hora:</span>
                                <span className="text-neutral-700 dark:text-neutral-300">{enrollment.date}</span>
                            </div>
                            {enrollment.payment_label && (
                                <div className="flex justify-between items-center py-1.5 border-b border-neutral-100 dark:border-neutral-800">
                                    <span className="text-neutral-500">Plan de Pago:</span>
                                    {enrollment.is_msi ? (
                                        <Badge className="bg-indigo-600 text-white">{enrollment.payment_label}</Badge>
                                    ) : (
                                        <span className="text-neutral-700 dark:text-neutral-300 font-medium">
                                            {enrollment.payment_label}
                                        </span>
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="rounded-xl border border-blue-200/80 bg-blue-50/70 p-4 text-left dark:border-blue-900/50 dark:bg-blue-950/20">
                            <div className="flex items-start gap-3">
                                <div className="flex shrink-0 items-center gap-1 rounded-lg bg-[#101E33] px-2 py-1.5 text-white">
                                    <Laptop className="h-3.5 w-3.5" />
                                    <Smartphone className="h-3.5 w-3.5" />
                                </div>
                                <div className="space-y-1">
                                    <p className="text-xs font-bold text-[#101E33] dark:text-blue-100">
                                        {isApproved
                                            ? '¡Tu licencia multiplataforma ya está lista!'
                                            : 'Tu licencia multiplataforma se activará al aprobar tu inscripción'}
                                    </p>
                                    <p className="text-[11px] leading-relaxed text-slate-600 dark:text-slate-300">
                                        Incluye 1 equipo Windows{appsSummary?.downloads.windows.version ? ` (v${appsSummary.downloads.windows.version})` : ''} y 1 dispositivo Android para estudiar desde cualquier lugar (1 sesión activa a la vez).
                                    </p>
                                    <Link
                                        href="/alumno/dispositivos"
                                        className="inline-flex items-center text-[11px] font-semibold text-blue-700 hover:underline dark:text-blue-300"
                                    >
                                        Descargar apps y administrar dispositivos <ArrowRight className="ml-1 h-3 w-3" />
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </CardContent>

                    <CardFooter className="p-6 pt-0 flex flex-col gap-3">
                        <Button asChild className="w-full bg-blue-600 hover:bg-blue-700 text-white h-11 font-medium">
                            <Link href="/alumno">
                                Ir a Mi Panel de Cursos <ArrowRight className="w-4 h-4 ml-1.5" />
                            </Link>
                        </Button>
                    </CardFooter>
                </Card>
            </div>
        </>
    );
}

Approved.layout = (page: any) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Inscripción', href: '#' },
            { title: 'Confirmación', href: '#' },
        ]}
    >
        {page}
    </AppLayout>
);
