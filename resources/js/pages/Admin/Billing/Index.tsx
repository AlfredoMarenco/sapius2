import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    FileCode2,
    FileText,
    Globe,
    Mail,
    PlusCircle,
    ReceiptText,
    Search,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';

interface AdminInvoice {
    id: number;
    user_id: number | null;
    student_name: string;
    invoice_scope: string;
    uuid: string | null;
    status: string;
    cancellation_motive: string | null;
    receiver_rfc: string;
    receiver_legal_name: string;
    total: number;
    concept_description: string;
    stamped_at: string | null;
    is_live: boolean;
}

interface StudentFiscalOption {
    user_id: number;
    name: string;
    email: string;
    rfc: string;
    legal_name: string;
    tax_regime: string;
    default_cfdi_use: string;
    default_payment_form: string;
}

interface Props {
    invoices: {
        data: AdminInvoice[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        current_page: number;
        last_page: number;
    };
    filters: { search?: string; status?: string };
    stats: {
        month_count: number;
        month_total: number;
        pending_global_count: number;
        pending_global_total: number;
        facturapi_configured: boolean;
        facturapi_live: boolean;
    };
    globalPreview: { year: number; month: number; count: number; total: number };
    studentsWithFiscal: StudentFiscalOption[];
    catalogs: {
        usos: Array<{ code: string; label: string }>;
        formas_pago: Array<{ code: string; label: string }>;
        motivos_cancelacion: Record<string, string>;
    };
}

export default function AdminBillingIndex({
    invoices,
    filters,
    stats,
    globalPreview,
    studentsWithFiscal,
    catalogs,
}: Props) {
    const { props } = usePage<any>();
    const flash = props.flash as { success?: string; error?: string } | undefined;

    const [search, setSearch] = useState(filters.search || '');
    const [isManualOpen, setIsManualOpen] = useState(false);
    const [isGlobalOpen, setIsGlobalOpen] = useState(false);
    const [cancelTarget, setCancelTarget] = useState<AdminInvoice | null>(null);

    const manualForm = useForm({
        user_id: studentsWithFiscal[0]?.user_id ? String(studentsWithFiscal[0].user_id) : '',
        description: '',
        amount: '',
        product_key: '86101700',
        tax_mode: 'iva_16',
        cfdi_use: studentsWithFiscal[0]?.default_cfdi_use || 'G03',
        payment_form: studentsWithFiscal[0]?.default_payment_form || '04',
    });

    const globalForm = useForm({
        year: globalPreview.year,
        month: globalPreview.month,
        payment_form: '04',
    });

    const cancelForm = useForm({
        motive: '02',
        substitution_uuid: '',
    });

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/facturacion', { search }, { preserveState: true });
    };

    const handleManualSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        manualForm.post('/admin/facturacion/emitir-manual', {
            preserveScroll: true,
            onSuccess: () => {
                setIsManualOpen(false);
                manualForm.reset('description', 'amount');
            },
        });
    };

    const handleGlobalSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        globalForm.post('/admin/facturacion/emitir-global', {
            preserveScroll: true,
            onSuccess: () => setIsGlobalOpen(false),
        });
    };

    const handleCancelSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!cancelTarget) return;
        cancelForm.post(`/admin/facturacion/${cancelTarget.id}/cancelar`, {
            preserveScroll: true,
            onSuccess: () => {
                setCancelTarget(null);
                cancelForm.reset();
            },
        });
    };

    return (
        <>
            <Head title="Facturación SAT (CFDI 4.0)" />

            <div className="w-full space-y-5 p-4 sm:p-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-[#101E33] dark:text-neutral-100 flex items-center gap-2">
                            <ReceiptText className="w-7 h-7 text-[#FF6B52]" />
                            Facturación Electrónica SAT (CFDI 4.0)
                        </h1>
                        <p className="text-xs sm:text-sm text-neutral-500 mt-0.5">
                            Emisión automática con Facturapi.io, historial de CFDIs, Factura Global mensual y cancelaciones ante el SAT.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={!stats.facturapi_configured}
                            onClick={() => setIsGlobalOpen(true)}
                            className="h-9 gap-1.5"
                        >
                            <Globe className="w-4 h-4 text-blue-600" />
                            Factura Global ({globalPreview.count})
                        </Button>
                        <Button
                            size="sm"
                            disabled={!stats.facturapi_configured || studentsWithFiscal.length === 0}
                            onClick={() => setIsManualOpen(true)}
                            className="h-9 bg-[#FF6B52] hover:bg-[#F0563C] text-white gap-1.5"
                        >
                            <PlusCircle className="w-4 h-4" />
                            Emitir Factura Manual
                        </Button>
                    </div>
                </div>

                {!stats.facturapi_configured && (
                    <div className="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-sm text-amber-900">
                        <AlertCircle className="w-4 h-4 text-amber-600 shrink-0" />
                        <span>
                            <strong>Facturapi no configurado:</strong> Agrega <code className="font-mono text-xs">FACTURAPI_API_KEY</code> en el archivo <code className="font-mono text-xs">.env</code> para habilitar el timbrado.
                        </span>
                    </div>
                )}

                {flash?.success && (
                    <div className="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm font-medium text-emerald-800">
                        <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {flash?.error && (
                    <div className="flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm font-medium text-red-800">
                        <AlertCircle className="w-4 h-4 text-red-600 shrink-0" />
                        <span>{flash.error}</span>
                    </div>
                )}

                {/* KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <Card>
                        <CardHeader className="pb-1">
                            <CardDescription className="text-xs">Facturas del Mes</CardDescription>
                            <CardTitle className="text-2xl font-bold">{stats.month_count}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-1">
                            <CardDescription className="text-xs">Total Facturado (Mes)</CardDescription>
                            <CardTitle className="text-2xl font-bold">${stats.month_total.toFixed(2)}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-1">
                            <CardDescription className="text-xs">Pendientes p/ Factura Global</CardDescription>
                            <CardTitle className="text-2xl font-bold">{stats.pending_global_count} (${stats.pending_global_total.toFixed(2)})</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-1">
                            <CardDescription className="text-xs">Modo Facturapi</CardDescription>
                            <CardTitle className="text-lg font-bold">
                                {!stats.facturapi_configured ? 'Sin configurar' : stats.facturapi_live ? 'Producción (Live)' : 'Pruebas (Sandbox)'}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                </div>

                {/* Buscador */}
                <form onSubmit={handleSearch} className="flex w-full max-w-md gap-2">
                    <div className="relative flex-1">
                        <Search className="w-4 h-4 absolute left-3 top-2.5 text-neutral-400" />
                        <Input
                            placeholder="Buscar por RFC, Razón Social o UUID..."
                            className="h-9 pl-9"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>
                    <Button type="submit" variant="secondary" size="sm" className="h-9">Buscar</Button>
                </form>

                {/* Tabla */}
                <Card className="overflow-hidden">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Receptor / RFC</TableHead>
                                <TableHead>Folio Fiscal (UUID)</TableHead>
                                <TableHead>Concepto</TableHead>
                                <TableHead>Total</TableHead>
                                <TableHead>Estatus</TableHead>
                                <TableHead className="text-right">Acciones</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {invoices.data.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={6} className="text-center py-10 text-neutral-400">
                                        No hay facturas registradas.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                invoices.data.map((inv) => (
                                    <TableRow key={inv.id}>
                                        <TableCell>
                                            <div className="font-semibold text-sm">{inv.receiver_legal_name}</div>
                                            <div className="text-xs font-mono text-neutral-500">{inv.receiver_rfc}</div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-mono text-xs">{inv.uuid || `ID #${inv.id}`}</div>
                                            <div className="text-[11px] text-neutral-400">{inv.stamped_at}</div>
                                        </TableCell>
                                        <TableCell className="text-xs max-w-xs truncate" title={inv.concept_description}>
                                            {inv.concept_description}
                                        </TableCell>
                                        <TableCell className="font-bold text-sm">${inv.total.toFixed(2)}</TableCell>
                                        <TableCell>
                                            <Badge className={inv.status === 'canceled' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'}>
                                                {inv.status === 'canceled' ? `Cancelada (${inv.cancellation_motive || ''})` : 'Vigente'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <Button asChild size="sm" variant="outline" className="h-8 px-2 text-xs">
                                                    <a href={`/admin/facturacion/${inv.id}/pdf`} target="_blank" rel="noopener noreferrer">
                                                        <FileText className="w-3.5 h-3.5 text-red-600" />
                                                    </a>
                                                </Button>
                                                <Button asChild size="sm" variant="outline" className="h-8 px-2 text-xs">
                                                    <a href={`/admin/facturacion/${inv.id}/xml`}>
                                                        <FileCode2 className="w-3.5 h-3.5 text-blue-600" />
                                                    </a>
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 px-2 text-xs"
                                                    onClick={() => router.post(`/admin/facturacion/${inv.id}/email`)}
                                                >
                                                    <Mail className="w-3.5 h-3.5 text-neutral-600" />
                                                </Button>
                                                {inv.status !== 'canceled' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="h-8 px-2 text-xs text-red-600 border-red-200"
                                                        onClick={() => setCancelTarget(inv)}
                                                    >
                                                        <XCircle className="w-3.5 h-3.5" />
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </Card>
            </div>

            {/* Modal Factura Manual */}
            <Dialog open={isManualOpen} onOpenChange={setIsManualOpen}>
                <DialogContent>
                    <form onSubmit={handleManualSubmit}>
                        <DialogHeader>
                            <DialogTitle>Emitir Factura Manual (CFDI 4.0)</DialogTitle>
                            <DialogDescription>Usa el Perfil Fiscal SAT guardado del alumno.</DialogDescription>
                        </DialogHeader>
                        <div className="space-y-3 py-4 text-sm">
                            <div className="space-y-1">
                                <Label>Alumno con Perfil Fiscal</Label>
                                <select
                                    value={manualForm.data.user_id}
                                    onChange={(e) => {
                                        const uid = e.target.value;
                                        const found = studentsWithFiscal.find((s) => String(s.user_id) === uid);
                                        manualForm.setData({
                                            ...manualForm.data,
                                            user_id: uid,
                                            cfdi_use: found?.default_cfdi_use || 'G03',
                                            payment_form: found?.default_payment_form || '04',
                                        });
                                    }}
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                    required
                                >
                                    {studentsWithFiscal.map((s) => (
                                        <option key={s.user_id} value={s.user_id}>
                                            {s.name} — {s.rfc}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <Label>Concepto / Descripción</Label>
                                <Input
                                    value={manualForm.data.description}
                                    onChange={(e) => manualForm.setData('description', e.target.value)}
                                    placeholder="Ej. Curso de Preparación EGEL Plus Medicina"
                                    required
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Importe Total (MXN)</Label>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min="1"
                                        value={manualForm.data.amount}
                                        onChange={(e) => manualForm.setData('amount', e.target.value)}
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Impuesto (IVA)</Label>
                                    <select
                                        value={manualForm.data.tax_mode}
                                        onChange={(e) => manualForm.setData('tax_mode', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                    >
                                        <option value="iva_16">IVA 16% incluido</option>
                                        <option value="iva_0">Tasa 0%</option>
                                        <option value="exempt">Exento</option>
                                    </select>
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Uso de CFDI</Label>
                                    <select
                                        value={manualForm.data.cfdi_use}
                                        onChange={(e) => manualForm.setData('cfdi_use', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                    >
                                        {catalogs.usos.map((u) => (
                                            <option key={u.code} value={u.code}>{u.label}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Forma de Pago</Label>
                                    <select
                                        value={manualForm.data.payment_form}
                                        onChange={(e) => manualForm.setData('payment_form', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                    >
                                        {catalogs.formas_pago.map((f) => (
                                            <option key={f.code} value={f.code}>{f.label}</option>
                                        ))}
                                    </select>
                                </div>
                            </div>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsManualOpen(false)}>Cancelar</Button>
                            <Button type="submit" disabled={manualForm.processing} className="bg-[#FF6B52] text-white">
                                {manualForm.processing ? 'Timbrando...' : 'Timbrar Factura'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Factura Global */}
            <Dialog open={isGlobalOpen} onOpenChange={setIsGlobalOpen}>
                <DialogContent>
                    <form onSubmit={handleGlobalSubmit}>
                        <DialogHeader>
                            <DialogTitle>Emitir Factura Global (Público en General)</DialogTitle>
                            <DialogDescription>
                                Agrupa las compras pagadas del mes que ningún alumno facturó individualmente (RFC XAXX010101000, Uso S01).
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-3 py-4 text-sm">
                            <div className="rounded-lg bg-blue-50 border border-blue-200 p-3 text-xs text-blue-900">
                                Operaciones pendientes en {globalPreview.month}/{globalPreview.year}: <strong>{globalPreview.count}</strong> · Total: <strong>${globalPreview.total.toFixed(2)} MXN</strong>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Mes</Label>
                                    <Input type="number" min={1} max={12} value={globalForm.data.month} onChange={(e) => globalForm.setData('month', Number(e.target.value))} />
                                </div>
                                <div className="space-y-1">
                                    <Label>Año</Label>
                                    <Input type="number" min={2024} max={2100} value={globalForm.data.year} onChange={(e) => globalForm.setData('year', Number(e.target.value))} />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label>Forma de Pago predominante</Label>
                                <select
                                    value={globalForm.data.payment_form}
                                    onChange={(e) => globalForm.setData('payment_form', e.target.value)}
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                >
                                    {catalogs.formas_pago.map((f) => (
                                        <option key={f.code} value={f.code}>{f.label}</option>
                                    ))}
                                </select>
                            </div>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsGlobalOpen(false)}>Cancelar</Button>
                            <Button type="submit" disabled={globalForm.processing} className="bg-[#101E33] text-white">
                                {globalForm.processing ? 'Timbrando...' : 'Timbrar Factura Global'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Cancelación SAT */}
            <Dialog open={Boolean(cancelTarget)} onOpenChange={(open) => !open && setCancelTarget(null)}>
                <DialogContent>
                    <form onSubmit={handleCancelSubmit}>
                        <DialogHeader>
                            <DialogTitle>Cancelar Factura ante el SAT</DialogTitle>
                            <DialogDescription>
                                UUID: <span className="font-mono">{cancelTarget?.uuid}</span>
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-3 py-4 text-sm">
                            <div className="space-y-1">
                                <Label>Motivo de Cancelación SAT</Label>
                                <select
                                    value={cancelForm.data.motive}
                                    onChange={(e) => cancelForm.setData('motive', e.target.value)}
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                >
                                    {Object.entries(catalogs.motivos_cancelacion).map(([code, label]) => (
                                        <option key={code} value={code}>{label}</option>
                                    ))}
                                </select>
                            </div>
                            {cancelForm.data.motive === '01' && (
                                <div className="space-y-1">
                                    <Label>UUID o ID de la Factura Sustituta *</Label>
                                    <Input
                                        value={cancelForm.data.substitution_uuid}
                                        onChange={(e) => cancelForm.setData('substitution_uuid', e.target.value)}
                                        placeholder="UUID de la nueva factura que reemplaza a esta"
                                        required
                                    />
                                </div>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCancelTarget(null)}>Cerrar</Button>
                            <Button type="submit" variant="destructive" disabled={cancelForm.processing}>
                                {cancelForm.processing ? 'Cancelando...' : 'Confirmar Cancelación SAT'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminBillingIndex.layout = (page: React.ReactNode) => (
    <AppLayout breadcrumbs={[{ title: 'Facturación SAT', href: '/admin/facturacion' }]}>
        {page}
    </AppLayout>
);
