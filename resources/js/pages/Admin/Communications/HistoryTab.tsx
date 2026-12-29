import axios from 'axios';
import { Eye, FileEdit, RefreshCw, Search, Trash2, User, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { CommunicationLogItem } from './types';

interface Props {
    initialHistory: CommunicationLogItem[];
    studentFilter: { id: number; name: string } | null;
    refreshTrigger: number;
    onClearStudentFilter: () => void;
    onSelectStudentFilter: (studentId: number, studentName: string) => void;
    onLoadInGenerator: (log: CommunicationLogItem) => void;
}

export function HistoryTab({
    initialHistory,
    studentFilter,
    refreshTrigger,
    onClearStudentFilter,
    onSelectStudentFilter,
    onLoadInGenerator,
}: Props) {
    const [logs, setLogs] = useState<CommunicationLogItem[]>(initialHistory);
    const [loading, setLoading] = useState(false);
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState<'all' | 'sent' | 'draft' | 'failed'>('all');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [detailLog, setDetailLog] = useState<CommunicationLogItem | null>(null);

    const fetchHistory = useCallback(async () => {
        setLoading(true);
        try {
            const res = await axios.get<{ history: CommunicationLogItem[] }>('/admin/comunicaciones/historial', {
                params: {
                    q: search.trim() || undefined,
                    status: status === 'all' ? undefined : status,
                    student_user_id: studentFilter?.id ?? undefined,
                    date_from: dateFrom || undefined,
                    date_to: dateTo || undefined,
                },
            });
            setLogs(res.data.history);
        } catch {
            toast.error('No se pudo cargar el historial.');
        } finally {
            setLoading(false);
        }
    }, [search, status, studentFilter, dateFrom, dateTo]);

    useEffect(() => {
        fetchHistory();
    }, [fetchHistory, refreshTrigger]);

    const handleDeleteDraft = async (log: CommunicationLogItem) => {
        if (!window.confirm('¿Eliminar este borrador?')) return;
        try {
            await axios.delete(`/admin/comunicaciones/borradores/${log.id}`);
            setLogs((prev) => prev.filter((l) => l.id !== log.id));
            toast.success('Borrador eliminado.');
        } catch {
            toast.error('No se pudo eliminar el borrador.');
        }
    };

    const statusBadge = (st: CommunicationLogItem['status']) => {
        if (st === 'sent') return <Badge className="bg-emerald-600 text-white">Enviado</Badge>;
        if (st === 'draft') return <Badge variant="secondary">Borrador</Badge>;
        return <Badge variant="destructive">Fallido</Badge>;
    };

    return (
        <div className="space-y-4">
            <Card>
                <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle>Historial de comunicaciones</CardTitle>
                            <CardDescription>
                                Consulta envíos, borradores y errores por alumno, fecha o responsable.
                            </CardDescription>
                        </div>
                        <Button variant="outline" size="sm" onClick={fetchHistory} disabled={loading}>
                            <RefreshCw className={`mr-1.5 h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} />
                            Actualizar
                        </Button>
                    </div>
                </CardHeader>

                <CardContent className="space-y-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar destinatario, correo, asunto, plantilla o admin..."
                                className="pl-9"
                            />
                        </div>
                        <Select value={status} onValueChange={(v) => setStatus(v as typeof status)}>
                            <SelectTrigger className="w-[150px]">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="sent">Enviados</SelectItem>
                                <SelectItem value="draft">Borradores</SelectItem>
                                <SelectItem value="failed">Fallidos</SelectItem>
                            </SelectContent>
                        </Select>
                        <Input
                            type="date"
                            value={dateFrom}
                            onChange={(e) => setDateFrom(e.target.value)}
                            className="w-[155px]"
                        />
                        <Input
                            type="date"
                            value={dateTo}
                            onChange={(e) => setDateTo(e.target.value)}
                            className="w-[155px]"
                        />
                    </div>

                    {studentFilter && (
                        <div className="inline-flex items-center gap-2 rounded-full border bg-muted/40 px-3 py-1 text-xs">
                            <User className="h-3.5 w-3.5" />
                            <span>
                                Filtrando por alumno: <strong>{studentFilter.name}</strong>
                            </span>
                            <button type="button" onClick={onClearStudentFilter} className="hover:text-destructive">
                                <X className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    )}

                    {logs.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                            No hay comunicaciones registradas con los filtros actuales.
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Destinatario</TableHead>
                                        <TableHead>Asunto / Plantilla</TableHead>
                                        <TableHead>Responsable</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="text-right">Acciones</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {logs.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="whitespace-nowrap text-xs text-muted-foreground">
                                                {new Date(log.sent_at || log.created_at || '').toLocaleString('es-MX')}
                                            </TableCell>
                                            <TableCell>
                                                <div className="font-medium">{log.recipient_name}</div>
                                                <div className="text-xs text-muted-foreground">{log.recipient_email || 'Sin correo'}</div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="max-w-xs truncate font-medium">{log.subject}</div>
                                                {log.template_name && (
                                                    <div className="text-xs text-muted-foreground">{log.template_name}</div>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">{log.admin_name}</TableCell>
                                            <TableCell>{statusBadge(log.status)}</TableCell>
                                            <TableCell className="text-right">
                                                <div className="inline-flex items-center gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Ver detalle"
                                                        onClick={() => setDetailLog(log)}
                                                    >
                                                        <Eye className="h-4 w-4" />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Cargar en generador"
                                                        onClick={() => onLoadInGenerator(log)}
                                                    >
                                                        <FileEdit className="h-4 w-4" />
                                                    </Button>
                                                    {log.student_user_id && (
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            title="Ver historial de este alumno"
                                                            onClick={() =>
                                                                onSelectStudentFilter(
                                                                    log.student_user_id!,
                                                                    log.recipient_name,
                                                                )
                                                            }
                                                        >
                                                            <User className="h-4 w-4" />
                                                        </Button>
                                                    )}
                                                    {log.status === 'draft' && (
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            title="Eliminar borrador"
                                                            onClick={() => handleDeleteDraft(log)}
                                                        >
                                                            <Trash2 className="h-4 w-4 text-destructive" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Dialog open={detailLog !== null} onOpenChange={(open) => !open && setDetailLog(null)}>
                <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{detailLog?.subject}</DialogTitle>
                        <DialogDescription>
                            Para: {detailLog?.recipient_name} ({detailLog?.recipient_email}) · Responsable:{' '}
                            {detailLog?.admin_name}
                        </DialogDescription>
                    </DialogHeader>
                    {detailLog?.error_message && (
                        <div className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive">
                            <strong>Error:</strong> {detailLog.error_message}
                        </div>
                    )}
                    {detailLog && (
                        <iframe
                            title="Detalle correo"
                            srcDoc={detailLog.rendered_html}
                            className="h-[520px] w-full rounded-lg border bg-white"
                        />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
