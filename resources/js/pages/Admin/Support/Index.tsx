import { Head, router } from '@inertiajs/react';
import { BookOpen, Edit, Plus, Send, Ticket, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';

interface AdminSupportProps {
    tickets: any[];
    articles: any[];
    filters: { status: string; search: string };
    stats: {
        open: number;
        answered: number;
        resolved: number;
        active_articles: number;
    };
}

export default function AdminSupportIndex({
    tickets = [],
    articles = [],
    filters,
    stats,
}: AdminSupportProps) {
    const [selectedTicket, setSelectedTicket] = useState<any | null>(
        tickets[0] ?? null,
    );
    const [replyMessage, setReplyMessage] = useState('');
    const [replyStatus, setReplyStatus] = useState('answered');
    const [sendingReply, setSendingReply] = useState(false);

    useEffect(() => {
        if (!selectedTicket) {
            if (tickets.length > 0) {
                setSelectedTicket(tickets[0]);
            }
            return;
        }
        const updated = tickets.find((t) => t.id === selectedTicket.id);
        setSelectedTicket(updated ?? tickets[0] ?? null);
    }, [tickets]);
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const [kbModalOpen, setKbModalOpen] = useState(false);
    const [editingArticle, setEditingArticle] = useState<any | null>(null);
    const [kbForm, setKbForm] = useState({
        category: 'general',
        title: '',
        keywords: '',
        content: '',
        action_label: '',
        action_url: '',
        is_active: true,
    });

    const applyFilters = (nextStatus = statusFilter, nextSearch = search) => {
        router.get(
            '/admin/soporte',
            { status: nextStatus, search: nextSearch },
            { preserveState: true, replace: true },
        );
    };

    const sendReply = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedTicket || !replyMessage.trim() || sendingReply) return;
        setSendingReply(true);
        router.post(
            `/admin/soporte/tickets/${selectedTicket.id}/reply`,
            { message: replyMessage, status: replyStatus },
            {
                preserveScroll: true,
                onSuccess: () => setReplyMessage(''),
                onFinish: () => setSendingReply(false),
            },
        );
    };

    const openCreateKb = () => {
        setEditingArticle(null);
        setKbForm({
            category: 'general',
            title: '',
            keywords: '',
            content: '',
            action_label: '',
            action_url: '',
            is_active: true,
        });
        setKbModalOpen(true);
    };

    const openEditKb = (article: any) => {
        setEditingArticle(article);
        setKbForm({
            category: article.category || 'general',
            title: article.title || '',
            keywords: article.keywords || '',
            content: article.content || '',
            action_label: article.action_label || '',
            action_url: article.action_url || '',
            is_active: Boolean(article.is_active),
        });
        setKbModalOpen(true);
    };

    const saveKb = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingArticle) {
            router.put(`/admin/soporte/kb/${editingArticle.id}`, kbForm, {
                onSuccess: () => setKbModalOpen(false),
            });
        } else {
            router.post('/admin/soporte/kb', kbForm, {
                onSuccess: () => setKbModalOpen(false),
            });
        }
    };

    return (
        <>
            <Head title="Soporte y Bot IA" />
            <div className="space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold">
                        Centro de Soporte y Base de Conocimiento IA
                    </h1>
                    <p className="text-sm text-neutral-500">
                        Atiende tickets escalados por los alumnos y administra los artículos que consulta el asistente.
                    </p>
                </div>

                <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
                    <Card className="p-4">
                        <p className="text-xs text-neutral-500">Tickets Abiertos</p>
                        <p className="text-2xl font-bold">{stats.open}</p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs text-neutral-500">Respondidos</p>
                        <p className="text-2xl font-bold">{stats.answered}</p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs text-neutral-500">Resueltos</p>
                        <p className="text-2xl font-bold">{stats.resolved}</p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs text-neutral-500">Artículos Bot Activos</p>
                        <p className="text-2xl font-bold">{stats.active_articles}</p>
                    </Card>
                </div>

                <Tabs defaultValue="tickets">
                    <TabsList>
                        <TabsTrigger value="tickets" className="gap-2">
                            <Ticket className="h-4 w-4" />
                            Tickets de Alumnos
                        </TabsTrigger>
                        <TabsTrigger value="kb" className="gap-2">
                            <BookOpen className="h-4 w-4" />
                            Base de Conocimiento ({articles.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="tickets" className="mt-4 space-y-4">
                        <div className="flex flex-wrap gap-3">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) =>
                                    e.key === 'Enter' && applyFilters(statusFilter, search)
                                }
                                placeholder="Buscar por folio, asunto o correo..."
                                className="max-w-xs"
                            />
                            <Select
                                value={statusFilter}
                                onValueChange={(v) => {
                                    setStatusFilter(v);
                                    applyFilters(v, search);
                                }}
                            >
                                <SelectTrigger className="w-44">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="open">Abiertos</SelectItem>
                                    <SelectItem value="answered">Respondidos</SelectItem>
                                    <SelectItem value="resolved">Resueltos</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                            <div className="space-y-2 lg:col-span-5">
                                {tickets.map((t) => (
                                    <button
                                        key={t.id}
                                        type="button"
                                        onClick={() => setSelectedTicket(t)}
                                        className={`w-full rounded-xl border p-3 text-left transition ${
                                            selectedTicket?.id === t.id
                                                ? 'border-blue-500 bg-blue-50/50 dark:bg-blue-950/20'
                                                : 'border-neutral-200 hover:bg-neutral-50 dark:border-neutral-800'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-mono text-neutral-500">
                                                {t.folio}
                                            </span>
                                            <Badge variant="outline">{t.status}</Badge>
                                        </div>
                                        <p className="mt-1 font-semibold text-sm">
                                            {t.subject}
                                        </p>
                                        <p className="text-xs text-neutral-500">
                                            {t.user?.nombre_completo || t.user?.email}
                                        </p>
                                    </button>
                                ))}
                            </div>

                            <div className="lg:col-span-7">
                                {selectedTicket ? (
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="text-lg">
                                                {selectedTicket.folio} — {selectedTicket.subject}
                                            </CardTitle>
                                            <p className="text-xs text-neutral-500">
                                                Alumno: {selectedTicket.user?.email} | Strikes:{' '}
                                                {selectedTicket.user?.strikes ?? 0} | Bloqueado:{' '}
                                                {selectedTicket.user?.is_blocked ? 'Sí' : 'No'}
                                            </p>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            <p className="whitespace-pre-line rounded-lg bg-neutral-50 p-3 text-sm dark:bg-neutral-900">
                                                {selectedTicket.description}
                                            </p>

                                            {selectedTicket.replies?.map((r: any) => (
                                                <div
                                                    key={r.id}
                                                    className={`rounded-lg p-3 text-xs ${
                                                        r.is_admin
                                                            ? 'border border-blue-200 bg-blue-50/60 dark:border-blue-900 dark:bg-blue-950/30'
                                                            : 'bg-neutral-100 dark:bg-neutral-800'
                                                    }`}
                                                >
                                                    <p className="font-semibold">
                                                        {r.is_admin ? 'Soporte' : 'Alumno'}
                                                    </p>
                                                    <p className="mt-1 whitespace-pre-line">
                                                        {r.message}
                                                    </p>
                                                </div>
                                            ))}

                                            <form onSubmit={sendReply} className="space-y-3 border-t pt-3">
                                                <Textarea
                                                    value={replyMessage}
                                                    onChange={(e) =>
                                                        setReplyMessage(e.target.value)
                                                    }
                                                    placeholder="Escribe la respuesta para el alumno..."
                                                    rows={3}
                                                    required
                                                />
                                                <div className="flex items-center justify-between gap-3">
                                                    <Select
                                                        value={replyStatus}
                                                        onValueChange={setReplyStatus}
                                                    >
                                                        <SelectTrigger className="w-44">
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="answered">
                                                                Marcar Respondido
                                                            </SelectItem>
                                                            <SelectItem value="resolved">
                                                                Marcar Resuelto
                                                            </SelectItem>
                                                            <SelectItem value="closed">
                                                                Cerrar Ticket
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                    <Button type="submit" disabled={sendingReply}>
                                                        <Send className="mr-2 h-4 w-4" />
                                                        {sendingReply ? 'Enviando...' : 'Enviar Respuesta'}
                                                    </Button>
                                                </div>
                                            </form>
                                        </CardContent>
                                    </Card>
                                ) : (
                                    <Card className="p-8 text-center text-sm text-neutral-500">
                                        Selecciona un ticket para ver su detalle.
                                    </Card>
                                )}
                            </div>
                        </div>
                    </TabsContent>

                    <TabsContent value="kb" className="mt-4 space-y-4">
                        <div className="flex justify-end">
                            <Button onClick={openCreateKb}>
                                <Plus className="mr-2 h-4 w-4" />
                                Nuevo Artículo
                            </Button>
                        </div>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            {articles.map((art) => (
                                <Card key={art.id} className="p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <Badge variant="outline">{art.category}</Badge>
                                            <h3 className="mt-1 font-semibold text-sm">
                                                {art.title}
                                            </h3>
                                        </div>
                                        <div className="flex gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => openEditKb(art)}
                                            >
                                                <Edit className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    router.delete(`/admin/soporte/kb/${art.id}`)
                                                }
                                            >
                                                <Trash2 className="h-4 w-4 text-red-500" />
                                            </Button>
                                        </div>
                                    </div>
                                    <p className="mt-2 line-clamp-3 text-xs text-neutral-600 dark:text-neutral-400">
                                        {art.content}
                                    </p>
                                </Card>
                            ))}
                        </div>
                    </TabsContent>
                </Tabs>
            </div>

            <Dialog open={kbModalOpen} onOpenChange={setKbModalOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingArticle ? 'Editar Artículo' : 'Nuevo Artículo'}
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={saveKb} className="space-y-3">
                        <div>
                            <Label>Categoría</Label>
                            <Input
                                value={kbForm.category}
                                onChange={(e) =>
                                    setKbForm((f) => ({ ...f, category: e.target.value }))
                                }
                                required
                            />
                        </div>
                        <div>
                            <Label>Título</Label>
                            <Input
                                value={kbForm.title}
                                onChange={(e) =>
                                    setKbForm((f) => ({ ...f, title: e.target.value }))
                                }
                                required
                            />
                        </div>
                        <div>
                            <Label>Palabras clave (separadas por coma)</Label>
                            <Input
                                value={kbForm.keywords}
                                onChange={(e) =>
                                    setKbForm((f) => ({ ...f, keywords: e.target.value }))
                                }
                            />
                        </div>
                        <div>
                            <Label>Contenido</Label>
                            <Textarea
                                rows={4}
                                value={kbForm.content}
                                onChange={(e) =>
                                    setKbForm((f) => ({ ...f, content: e.target.value }))
                                }
                                required
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <div>
                                <Label>Botón (opcional)</Label>
                                <Input
                                    value={kbForm.action_label}
                                    onChange={(e) =>
                                        setKbForm((f) => ({
                                            ...f,
                                            action_label: e.target.value,
                                        }))
                                    }
                                />
                            </div>
                            <div>
                                <Label>URL botón (opcional)</Label>
                                <Input
                                    value={kbForm.action_url}
                                    onChange={(e) =>
                                        setKbForm((f) => ({
                                            ...f,
                                            action_url: e.target.value,
                                        }))
                                    }
                                />
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Switch
                                checked={kbForm.is_active}
                                onCheckedChange={(v) =>
                                    setKbForm((f) => ({ ...f, is_active: v }))
                                }
                            />
                            <Label>Artículo activo</Label>
                        </div>
                        <DialogFooter>
                            <Button type="submit">Guardar</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminSupportIndex.layout = (page: ReactNode) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Panel de Control', href: '/admin' },
            { title: 'Soporte y Bot IA', href: '/admin/soporte' },
        ]}
    >
        {page}
    </AppLayout>
);
