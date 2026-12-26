import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    Bot,
    ExternalLink,
    Headset,
    Loader2,
    MessageSquarePlus,
    Send,
    Sparkles,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

export interface ChatAction {
    label: string;
    url: string;
}

export interface ChatMessage {
    id: number | string;
    sender_type: 'student' | 'bot' | 'admin';
    content: string;
    provider?: string | null;
    actions?: ChatAction[];
    created_at?: string;
}

interface WidgetProps {
    isBlockedScreen?: boolean;
    embedded?: boolean;
    onTicketCreated?: (ticket: any) => void;
}

export function StudentSupportChatWidget({
    isBlockedScreen = false,
    embedded = false,
    onTicketCreated,
}: WidgetProps) {
    const page = usePage<any>();
    const componentName = String(page.component || '');
    const pathname =
        typeof window !== 'undefined' ? window.location.pathname : '';

    // Ocultamiento estricto durante exámenes/simuladores activos o salas embebidas
    const isHiddenRoute =
        componentName.startsWith('User/Exams/Take') ||
        (pathname.includes('/exams/') && pathname.includes('/take')) ||
        pathname.includes('/embed') ||
        (!embedded && pathname === '/alumno/soporte');

    const [isOpen, setIsOpen] = useState(embedded);
    const [loadingState, setLoadingState] = useState(false);
    const [sending, setSending] = useState(false);
    const [conversationId, setConversationId] = useState<number | null>(null);
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [quickPrompts, setQuickPrompts] = useState<string[]>([]);
    const [answeredTickets, setAnsweredTickets] = useState(0);
    const [input, setInput] = useState('');

    // Modal inline para escalar a ticket humano
    const [showTicketForm, setShowTicketForm] = useState(false);
    const [ticketSubject, setTicketSubject] = useState('');
    const [ticketDescription, setTicketDescription] = useState('');
    const [creatingTicket, setCreatingTicket] = useState(false);

    const endRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        if (isHiddenRoute) {
            return;
        }
        if (!isOpen && !embedded) {
            return;
        }

        let cancelled = false;
        const fetchState = async () => {
            setLoadingState(true);
            try {
                const { data } = await axios.get('/alumno/soporte/bot/state');
                if (cancelled) return;
                setConversationId(data.conversation_id ?? null);
                setMessages(Array.isArray(data.messages) ? data.messages : []);
                setQuickPrompts(
                    Array.isArray(data.quick_prompts) ? data.quick_prompts : [],
                );
                setAnsweredTickets(Number(data.answered_tickets_count ?? 0));
            } catch {
                // Silencioso para no interrumpir navegación
            } finally {
                if (!cancelled) {
                    setLoadingState(false);
                }
            }
        };

        fetchState();

        return () => {
            cancelled = true;
        };
    }, [isOpen, embedded, isHiddenRoute]);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages, sending, showTicketForm]);

    if (isHiddenRoute) {
        return null;
    }

    const sendMessage = async (textToSend?: string) => {
        const text = (textToSend ?? input).trim();
        if (!text || sending) return;

        setInput('');
        setSending(true);

        const tempId = `temp-${Date.now()}`;
        setMessages((prev) => [
            ...prev,
            {
                id: tempId,
                sender_type: 'student',
                content: text,
            },
        ]);

        try {
            const { data } = await axios.post('/alumno/soporte/bot/message', {
                message: text,
                conversation_id: conversationId,
            });

            setConversationId(data.conversation_id ?? conversationId);
            setMessages((prev) => [
                ...prev.filter((m) => m.id !== tempId),
                data.student_message,
                data.bot_message,
            ]);
        } catch {
            toast.error('No se pudo enviar tu mensaje. Intenta nuevamente.');
            setMessages((prev) => prev.filter((m) => m.id !== tempId));
        } finally {
            setSending(false);
        }
    };

    const startNewConversation = async () => {
        try {
            const { data } = await axios.post('/alumno/soporte/bot/new');
            setConversationId(data.conversation_id);
            setMessages([]);
            setShowTicketForm(false);
        } catch {
            toast.error('No se pudo iniciar una nueva conversación.');
        }
    };

    const openEscalation = () => {
        const lastStudentMsg = [...messages]
            .reverse()
            .find((m) => m.sender_type === 'student')?.content;
        setTicketSubject(
            isBlockedScreen
                ? 'Solicitud de revisión de cuenta bloqueada'
                : lastStudentMsg
                  ? lastStudentMsg.slice(0, 90)
                  : 'Ayuda con mi plataforma Sapius',
        );
        setTicketDescription(
            lastStudentMsg
                ? `Consulta previa en el asistente: "${lastStudentMsg}"\n\nDetalles adicionales: `
                : '',
        );
        setShowTicketForm(true);
    };

    const submitTicket = async (e: React.FormEvent) => {
        e.preventDefault();
        if (creatingTicket) return;
        setCreatingTicket(true);

        try {
            const { data } = await axios.post('/alumno/soporte/tickets', {
                subject: ticketSubject,
                description: ticketDescription,
                category: isBlockedScreen ? 'strikes_seguridad' : 'general',
                conversation_id: conversationId,
            });

            toast.success(`Ticket ${data.ticket.folio} enviado a soporte.`);
            setShowTicketForm(false);
            setTicketSubject('');
            setTicketDescription('');
            setMessages((prev) => [
                ...prev,
                {
                    id: `ticket-${Date.now()}`,
                    sender_type: 'bot',
                    content: `Listo, creé el ticket **${data.ticket.folio}** y notifiqué a nuestro equipo de soporte. Podrás ver su respuesta en la sección de Soporte.`,
                    actions: [{ label: 'Ver mis tickets', url: '/alumno/soporte' }],
                },
            ]);
            onTicketCreated?.(data.ticket);
        } catch {
            toast.error(
                'Verifica que el asunto (mín. 4 caracteres) y la descripción (mín. 8) sean válidos.',
            );
        } finally {
            setCreatingTicket(false);
        }
    };

    const chatBody = (
        <div
            data-anticheat-allow-input="true"
            className={
                embedded
                    ? 'flex h-[540px] flex-col overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-sm dark:border-neutral-800 dark:bg-neutral-950'
                    : 'flex h-[500px] w-[360px] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-2xl dark:border-neutral-800 dark:bg-neutral-950'
            }
        >
            {/* Header */}
            <div className="flex items-center justify-between border-b border-neutral-200 bg-blue-600 px-4 py-3 text-white dark:border-neutral-800">
                <div className="flex items-center gap-2.5">
                    <div className="flex h-8 w-8 items-center justify-center rounded-full bg-white/20">
                        <Bot className="h-4 w-4" />
                    </div>
                    <div>
                        <p className="text-sm font-semibold leading-tight">
                            Asistente Sapius
                        </p>
                        <p className="text-[11px] text-blue-100">
                            Soporte de plataforma 24/7
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-1">
                    <button
                        type="button"
                        onClick={startNewConversation}
                        title="Nueva conversación"
                        className="rounded-lg p-1.5 text-white/80 transition hover:bg-white/15 hover:text-white"
                    >
                        <MessageSquarePlus className="h-4 w-4" />
                    </button>
                    {!embedded && (
                        <button
                            type="button"
                            onClick={() => setIsOpen(false)}
                            title="Cerrar"
                            className="rounded-lg p-1.5 text-white/80 transition hover:bg-white/15 hover:text-white"
                        >
                            <X className="h-4 w-4" />
                        </button>
                    )}
                </div>
            </div>

            {/* Messages */}
            <div className="flex-1 space-y-3 overflow-y-auto p-3.5 text-sm">
                {loadingState && messages.length === 0 ? (
                    <div className="flex h-full items-center justify-center text-neutral-400">
                        <Loader2 className="h-5 w-5 animate-spin" />
                    </div>
                ) : (
                    <>
                        {messages.length === 0 && (
                            <div className="space-y-3 rounded-xl border border-blue-100 bg-blue-50/70 p-3 text-xs text-neutral-700 dark:border-blue-900/40 dark:bg-blue-950/30 dark:text-neutral-200">
                                <p className="font-semibold text-blue-900 dark:text-blue-200">
                                    ¡Hola! Soy tu asistente de soporte técnico y administrativo.
                                </p>
                                <p>
                                    Puedo ayudarte con tu expediente, aplicación Electron/MAC, strikes, envíos, facturas SAT y clases Zoom. (No respondo preguntas de exámenes o temas académicos).
                                </p>
                                {quickPrompts.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5 pt-1">
                                        {quickPrompts.map((prompt) => (
                                            <button
                                                key={prompt}
                                                type="button"
                                                onClick={() => sendMessage(prompt)}
                                                className="rounded-full border border-blue-200 bg-white px-2.5 py-1 text-left text-[11px] font-medium text-blue-700 transition hover:bg-blue-100 dark:border-blue-800 dark:bg-neutral-900 dark:text-blue-300"
                                            >
                                                {prompt}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        {messages.map((msg) => {
                            const isStudent = msg.sender_type === 'student';
                            return (
                                <div
                                    key={msg.id}
                                    className={`flex flex-col ${isStudent ? 'items-end' : 'items-start'}`}
                                >
                                    <div
                                        className={`max-w-[85%] whitespace-pre-line rounded-2xl px-3.5 py-2 text-xs leading-relaxed ${
                                            isStudent
                                                ? 'bg-blue-600 text-white'
                                                : 'bg-neutral-100 text-neutral-800 dark:bg-neutral-800 dark:text-neutral-100'
                                        }`}
                                    >
                                        {msg.content}
                                    </div>
                                    {!isStudent &&
                                        Array.isArray(msg.actions) &&
                                        msg.actions.length > 0 && (
                                            <div className="mt-1.5 flex flex-wrap gap-1.5">
                                                {msg.actions.map((action) => (
                                                    <button
                                                        key={action.url}
                                                        type="button"
                                                        onClick={() =>
                                                            router.visit(action.url)
                                                        }
                                                        className="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-medium text-blue-700 transition hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-300"
                                                    >
                                                        {action.label}
                                                        <ExternalLink className="h-3 w-3" />
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                </div>
                            );
                        })}

                        {sending && (
                            <div className="flex items-center gap-2 text-xs text-neutral-400">
                                <Sparkles className="h-3.5 w-3.5 animate-pulse text-blue-500" />
                                Escribiendo respuesta...
                            </div>
                        )}

                        {showTicketForm && (
                            <form
                                onSubmit={submitTicket}
                                className="space-y-2.5 rounded-xl border border-neutral-200 bg-neutral-50 p-3 dark:border-neutral-800 dark:bg-neutral-900"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-semibold">
                                        Escalar a Soporte Humano
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => setShowTicketForm(false)}
                                        className="text-xs text-neutral-400 hover:text-neutral-600"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                                <Input
                                    value={ticketSubject}
                                    onChange={(e) => setTicketSubject(e.target.value)}
                                    placeholder="Asunto breve"
                                    required
                                    className="h-8 text-xs"
                                />
                                <Textarea
                                    value={ticketDescription}
                                    onChange={(e) =>
                                        setTicketDescription(e.target.value)
                                    }
                                    placeholder="Describe tu problema para nuestro equipo..."
                                    rows={3}
                                    required
                                    className="text-xs"
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={creatingTicket}
                                    className="w-full bg-blue-600 text-xs text-white hover:bg-blue-700"
                                >
                                    {creatingTicket
                                        ? 'Enviando ticket...'
                                        : 'Crear Ticket de Soporte'}
                                </Button>
                            </form>
                        )}
                    </>
                )}
                <div ref={endRef} />
            </div>

            {/* Footer */}
            <div className="border-t border-neutral-200 p-2.5 dark:border-neutral-800">
                {!showTicketForm && (
                    <div className="mb-2 flex justify-end">
                        <button
                            type="button"
                            onClick={openEscalation}
                            className="inline-flex items-center gap-1 text-[11px] font-medium text-blue-600 hover:underline dark:text-blue-400"
                        >
                            <Headset className="h-3.5 w-3.5" />
                            Hablar con soporte humano / Crear ticket
                        </button>
                    </div>
                )}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        sendMessage();
                    }}
                    className="flex items-center gap-2"
                >
                    <Input
                        value={input}
                        onChange={(e) => setInput(e.target.value)}
                        placeholder="Escribe tu duda sobre la plataforma..."
                        disabled={sending}
                        className="h-9 text-xs"
                    />
                    <Button
                        type="submit"
                        size="icon"
                        disabled={sending || !input.trim()}
                        className="h-9 w-9 shrink-0 bg-blue-600 text-white hover:bg-blue-700"
                    >
                        <Send className="h-4 w-4" />
                    </Button>
                </form>
            </div>
        </div>
    );

    if (embedded) {
        return chatBody;
    }

    return (
        <div className="fixed right-5 bottom-5 z-50 flex flex-col items-end gap-3">
            {isOpen && chatBody}
            <button
                type="button"
                onClick={() => setIsOpen((prev) => !prev)}
                className="relative flex h-13 w-13 items-center justify-center rounded-full bg-blue-600 text-white shadow-lg transition hover:scale-105 hover:bg-blue-700 focus:outline-none"
                aria-label="Abrir asistente de soporte Sapius"
            >
                {isOpen ? (
                    <X className="h-6 w-6" />
                ) : (
                    <Bot className="h-6 w-6" />
                )}
                {!isOpen && answeredTickets > 0 && (
                    <span className="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-emerald-500 px-1 text-[10px] font-bold text-white">
                        {answeredTickets}
                    </span>
                )}
            </button>
        </div>
    );
}
