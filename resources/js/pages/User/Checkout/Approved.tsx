import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, ArrowRight, Clock } from 'lucide-react';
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
}

export default function Approved({ enrollment }: ApprovedProps) {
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
