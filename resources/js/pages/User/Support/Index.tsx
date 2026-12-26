import AppLayout from '@/layouts/app-layout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    AlertCircle,
    Bot,
    CheckCircle2,
    Mail,
    MessageSquare,
    Send,
    Ticket,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { StudentSupportChatWidget } from '@/components/support/StudentSupportChatWidget';

interface TicketReplyItem {
    id: number;
    is_admin: boolean;
    message: string;
    created_at: string;
    user?: {
        nombre?: string;
        apellido?: string;
    };
}

interface StudentTicketItem {
    id: number;
    folio: string;
    subject: string;
    description: string;
    status: 'open' | 'answered' | 'resolved' | 'closed';
    created_at: string;
    replies: TicketReplyItem[];
}

interface SupportProps {
    user: {
        name: string;
        email: string;
    };
    tickets?: StudentTicketItem[];
}

const STATUS_LABELS: Record<string, { label: string; className: string }> = {
    open: { label: 'Abierto', className: 'bg-amber-100 text-amber-800' },
    answered: {
        label: 'Respondido por Soporte',
        className: 'bg-blue-100 text-blue-800',
    },
    resolved: { label: 'Resuelto', className: 'bg-emerald-100 text-emerald-800' },
    closed: { label: 'Cerrado', className: 'bg-neutral-200 text-neutral-700' },
};

export default function Support({ user, tickets: initialTickets = [] }: SupportProps) {
    const { props } = usePage<any>();
    const flash = props.flash as
        | { success?: string | null; error?: string | null }
        | undefined;
    const [submittedSuccess, setSubmittedSuccess] = useState(false);
    const [tickets, setTickets] = useState<StudentTicketItem[]>(initialTickets);
    const [replyMap, setReplyMap] = useState<Record<number, string>>({});
    const [sendingReplyId, setSendingReplyId] = useState<number | null>(null);

    useEffect(() => {
        setTickets(initialTickets);
    }, [initialTickets]);

    const { data, setData, post, processing, reset, errors } = useForm({
        asunto: '',
        comentario: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setSubmittedSuccess(false);
        post('/alumno/soporte', {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setSubmittedSuccess(true);
                router.reload({ only: ['tickets'] });
            },
        });
    };

    const handleReply = async (ticketId: number) => {
        const message = (replyMap[ticketId] || '').trim();
        if (!message) return;

        setSendingReplyId(ticketId);
        try {
            const res = await axios.post(
                `/alumno/soporte/tickets/${ticketId}/reply`,
                { message },
            );
            setTickets((prev) =>
                prev.map((t) =>
                    t.id === ticketId
                        ? {
                              ...t,
                              status: res.data.status,
                              replies: [...(t.replies || []), res.data.reply],
                          }
                        : t,
                ),
            );
            setReplyMap((prev) => ({ ...prev, [ticketId]: '' }));
            toast.success('Respuesta enviada.');
        } catch {
            toast.error('No se pudo enviar tu respuesta.');
        } finally {
            setSendingReplyId(null);
        }
    };

    const successMessage =
        flash?.success ||
        (submittedSuccess
            ? '¡Gracias! Tu ticket ha sido enviado a nuestro equipo de soporte.'
            : null);

    return (
        <>
            <Head title="Soporte y Atención al Alumno" />

            <div className="w-full space-y-6 px-4 py-8 sm:px-6 lg:px-8">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight text-neutral-900 dark:text-neutral-100">
                        Centro de Soporte y Ayuda
                    </h1>
                    <p className="mt-1 text-sm text-neutral-500">
                        Resuelve dudas de la plataforma al instante con el Asistente Sapius o da seguimiento a tus tickets.
                    </p>
                </div>

                {successMessage && (
                    <div className="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-800 shadow-xs dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200">
                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
                        <div className="text-sm font-medium">{successMessage}</div>
                    </div>
                )}

                {flash?.error && (
                    <div className="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-red-800 shadow-xs dark:border-red-800 dark:bg-red-950/30 dark:text-red-200">
                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-red-600" />
                        <div className="text-sm font-medium">{flash.error}</div>
                    </div>
                )}

                <Tabs defaultValue="assistant" className="w-full">
                    <TabsList className="grid w-full max-w-md grid-cols-2">
                        <TabsTrigger value="assistant" className="gap-2">
                            <Bot className="h-4 w-4" />
                            Asistente Virtual
                        </TabsTrigger>
                        <TabsTrigger value="tickets" className="gap-2">
                            <Ticket className="h-4 w-4" />
                            Mis Tickets ({tickets.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="assistant" className="mt-6">
                        <div className="grid grid-cols-1 items-start gap-8 md:grid-cols-12">
                            <div className="md:col-span-8">
                                <StudentSupportChatWidget
                                    embedded
                                    onTicketCreated={(ticket) =>
                                        setTickets((prev) => [ticket, ...prev])
                                    }
                                />
                            </div>

                            <div className="space-y-4 md:col-span-4">
                                <Card className="space-y-4 border-blue-100 bg-blue-50/50 p-5 dark:border-blue-900/30 dark:bg-blue-950/20">
                                    <h3 className="text-sm font-bold text-blue-950 dark:text-blue-100">
                                        Canales de Atención Directa
                                    </h3>
                                    <div className="space-y-3 text-xs text-neutral-600 dark:text-neutral-400">
                                        <div className="flex items-center gap-2.5">
                                            <Mail className="h-4 w-4 text-blue-600" />
                                            <span>atencion@sapius.com.mx</span>
                                        </div>
                                        <div className="flex items-center gap-2.5">
                                            <MessageSquare className="h-4 w-4 text-emerald-600" />
                                            <span>Lunes a Viernes: 8:00 - 18:00 hrs</span>
                                        </div>
                                    </div>
                                </Card>
                            </div>
                        </div>
                    </TabsContent>

                    <TabsContent value="tickets" className="mt-6 space-y-6">
                        <div className="grid grid-cols-1 items-start gap-8 md:grid-cols-12">
                            <div className="space-y-4 md:col-span-7">
                                {tickets.length === 0 ? (
                                    <Card className="p-8 text-center text-sm text-neutral-500">
                                        Aún no tienes tickets de soporte registrados.
                                    </Card>
                                ) : (
                                    tickets.map((ticket) => {
                                        const st =
                                            STATUS_LABELS[ticket.status] ||
                                            STATUS_LABELS.open;
                                        return (
                                            <Card key={ticket.id}>
                                                <CardHeader className="pb-3">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div>
                                                            <span className="font-mono text-xs text-neutral-500">
                                                                {ticket.folio}
                                                            </span>
                                                            <CardTitle className="text-base">
                                                                {ticket.subject}
                                                            </CardTitle>
                                                        </div>
                                                        <Badge className={st.className}>
                                                            {st.label}
                                                        </Badge>
                                                    </div>
                                                </CardHeader>
                                                <CardContent className="space-y-3 text-sm">
                                                    <p className="whitespace-pre-line text-neutral-700 dark:text-neutral-300">
                                                        {ticket.description}
                                                    </p>

                                                    {ticket.replies?.length > 0 && (
                                                        <div className="space-y-2 border-t pt-3">
                                                            {ticket.replies.map((rep) => (
                                                                <div
                                                                    key={rep.id}
                                                                    className={`rounded-lg p-3 text-xs ${
                                                                        rep.is_admin
                                                                            ? 'border border-blue-200 bg-blue-50/70 dark:border-blue-900 dark:bg-blue-950/30'
                                                                            : 'bg-neutral-100 dark:bg-neutral-900'
                                                                    }`}
                                                                >
                                                                    <p className="mb-1 font-semibold">
                                                                        {rep.is_admin
                                                                            ? 'Equipo Sapius'
                                                                            : 'Tú'}
                                                                    </p>
                                                                    <p className="whitespace-pre-line">
                                                                        {rep.message}
                                                                    </p>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}

                                                    {ticket.status !== 'closed' && (
                                                        <div className="flex gap-2 pt-2">
                                                            <Input
                                                                value={
                                                                    replyMap[ticket.id] ||
                                                                    ''
                                                                }
                                                                onChange={(e) =>
                                                                    setReplyMap((p) => ({
                                                                        ...p,
                                                                        [ticket.id]:
                                                                            e.target
                                                                                .value,
                                                                    }))
                                                                }
                                                                placeholder="Escribe una respuesta..."
                                                                className="text-xs"
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                disabled={
                                                                    sendingReplyId ===
                                                                    ticket.id
                                                                }
                                                                onClick={() =>
                                                                    handleReply(ticket.id)
                                                                }
                                                            >
                                                                Responder
                                                            </Button>
                                                        </div>
                                                    )}
                                                </CardContent>
                                            </Card>
                                        );
                                    })
                                )}
                            </div>

                            <div className="md:col-span-5">
                                <Card className="border-neutral-200/80 shadow-sm dark:border-neutral-800">
                                    <CardHeader>
                                        <CardTitle className="text-lg font-bold">
                                            Nuevo Ticket Directo
                                        </CardTitle>
                                        <CardDescription>
                                            Responderemos en tu cuenta y al correo ({user.email})
                                        </CardDescription>
                                    </CardHeader>
                                    <form onSubmit={handleSubmit}>
                                        <CardContent className="space-y-4">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="asunto">
                                                    Asunto del Mensaje
                                                </Label>
                                                <Input
                                                    id="asunto"
                                                    value={data.asunto}
                                                    onChange={(e) =>
                                                        setData('asunto', e.target.value)
                                                    }
                                                    placeholder="Ej. Cambio de computadora / MAC"
                                                    required
                                                />
                                                {errors.asunto && (
                                                    <p className="text-xs text-red-500">
                                                        {errors.asunto}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="comentario">
                                                    Descripción Detallada
                                                </Label>
                                                <Textarea
                                                    id="comentario"
                                                    rows={5}
                                                    value={data.comentario}
                                                    onChange={(e) =>
                                                        setData(
                                                            'comentario',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Explícanos tu situación con la mayor precisión posible..."
                                                    required
                                                />
                                                {errors.comentario && (
                                                    <p className="text-xs text-red-500">
                                                        {errors.comentario}
                                                    </p>
                                                )}
                                            </div>

                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                className="w-full bg-blue-600 font-medium text-white hover:bg-blue-700"
                                            >
                                                <Send className="mr-2 h-4 w-4" />
                                                {processing
                                                    ? 'Enviando...'
                                                    : 'Enviar Ticket'}
                                            </Button>
                                        </CardContent>
                                    </form>
                                </Card>
                            </div>
                        </div>
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}

Support.layout = (page: any) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Panel de Alumno', href: '/alumno' },
            { title: 'Soporte', href: '#' },
        ]}
    >
        {page}
    </AppLayout>
);
