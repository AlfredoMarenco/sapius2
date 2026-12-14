import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    FileCode2,
    FileText,
    Mail,
    ReceiptText,
    Settings,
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

interface PurchaseItem {
    source_type: 'enrollment' | 'material_shipment';
    source_id: number;
    category: string;
    title: string;
    description: string;
    reference: string;
    amount: number;
    purchased_at: string;
    is_same_month: boolean;
    invoiced: boolean;
    invoice_id: number | null;
    invoice_uuid: string | null;
    can_student_invoice: boolean;
}

interface InvoiceItem {
    id: number;
    uuid: string | null;
    status: string;
    receiver_rfc: string;
    receiver_legal_name: string;
    cfdi_use: string;
    payment_form: string;
    total: number;
    concept_description: string;
    stamped_at: string | null;
    is_live: boolean;
}

interface Props {
    fiscalProfile: {
        rfc: string;
        legal_name: string;
        tax_regime: string;
        postal_code: string;
        default_cfdi_use: string;
        default_payment_form: string;
        billing_email: string;
    } | null;
    purchases: PurchaseItem[];
    invoices: InvoiceItem[];
    facturapiConfigured: boolean;
    catalogs: {
        usos: Array<{ code: string; label: string }>;
        formas_pago: Array<{ code: string; label: string }>;
    };
}

export default function StudentBillingIndex({
    fiscalProfile,
    purchases,
    invoices,
    facturapiConfigured,
    catalogs,
}: Props) {
    const { props } = usePage<any>();
    const flash = props.flash as { success?: string; error?: string } | undefined;

    const [selectedPurchase, setSelectedPurchase] = useState<PurchaseItem | null>(null);
    const stampForm = useForm({
        source_type: 'enrollment',
        source_id: 0,
        cfdi_use: fiscalProfile?.default_cfdi_use || 'G03',
        payment_form: fiscalProfile?.default_payment_form || '04',
        email: fiscalProfile?.billing_email || '',
    });

    const openStampModal = (purchase: PurchaseItem) => {
        setSelectedPurchase(purchase);
        stampForm.setData({
            source_type: purchase.source_type,
            source_id: purchase.source_id,
            cfdi_use: fiscalProfile?.default_cfdi_use || 'G03',
            payment_form: fiscalProfile?.default_payment_form || '04',
            email: fiscalProfile?.billing_email || '',
        });
    };

    const handleStampSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        stampForm.post('/alumno/facturacion/emitir', {
            preserveScroll: true,
            onSuccess: () => setSelectedPurchase(null),
        });
    };

    return (
        <>
            <Head title="Mis Compras y Facturas (SAT)" />

            <div className="w-full space-y-6 p-4 sm:p-6 lg:p-8">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-[#101E33] dark:text-neutral-100 flex items-center gap-2">
                            <ReceiptText className="w-7 h-7 text-[#FF6B52]" />
                            Mis Compras y Facturas (SAT)
                        </h1>
                        <p className="text-sm text-neutral-500 mt-0.5">
                            Genera tu factura electrónica CFDI 4.0 durante el mes de tu compra y descarga tus archivos PDF y XML.
                        </p>
                    </div>
                    <Button asChild variant="outline" size="sm" className="gap-2 self-start sm:self-auto">
                        <Link href="/settings/fiscal">
                            <Settings className="w-4 h-4" />
                            {fiscalProfile ? 'Editar mis Datos Fiscales' : 'Configurar Datos Fiscales'}
                        </Link>
                    </Button>
                </div>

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

                {!fiscalProfile && (
                    <Card className="border-amber-200 bg-amber-50/70">
                        <CardContent className="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="text-sm text-amber-900">
                                <strong>Aún no has guardado tus Datos Fiscales.</strong> Configura tu RFC, Razón Social, Régimen y Código Postal para poder facturar en 1 clic.
                            </div>
                            <Button asChild size="sm" className="bg-[#101E33] text-white shrink-0">
                                <Link href="/settings/fiscal">Configurar ahora</Link>
                            </Button>
                        </CardContent>
                    </Card>
                )}

                {fiscalProfile && (
                    <Card className="border-neutral-200/80">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-bold text-neutral-700">Perfil Fiscal Activo</CardTitle>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                            <div>
                                <span className="text-neutral-400 block">RFC</span>
                                <span className="font-mono font-bold text-sm">{fiscalProfile.rfc}</span>
                            </div>
                            <div className="sm:col-span-2">
                                <span className="text-neutral-400 block">Razón Social</span>
                                <span className="font-semibold">{fiscalProfile.legal_name}</span>
                            </div>
                            <div>
                                <span className="text-neutral-400 block">Régimen / C.P.</span>
                                <span className="font-semibold">{fiscalProfile.tax_regime} · CP {fiscalProfile.postal_code}</span>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Compras Pagadas */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-bold">Compras Pagadas Elegibles</CardTitle>
                        <CardDescription className="text-xs">
                            La autofacturación en línea está disponible durante el mismo mes calendario de la compra.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {purchases.length === 0 ? (
                            <p className="text-sm text-neutral-500 py-6 text-center">No tienes compras pagadas registradas aún.</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Concepto</TableHead>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Importe</TableHead>
                                        <TableHead className="text-right">Acción</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {purchases.map((p) => (
                                        <TableRow key={`${p.source_type}-${p.source_id}`}>
                                            <TableCell>
                                                <div className="font-semibold text-sm">{p.title}</div>
                                                <div className="text-xs text-neutral-500">{p.category} · Ref: {p.reference}</div>
                                            </TableCell>
                                            <TableCell className="text-xs text-neutral-600">{p.purchased_at}</TableCell>
                                            <TableCell className="font-bold text-sm">${p.amount.toFixed(2)} MXN</TableCell>
                                            <TableCell className="text-right">
                                                {p.invoiced ? (
                                                    <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">Facturada</Badge>
                                                ) : p.can_student_invoice ? (
                                                    <Button
                                                        size="sm"
                                                        disabled={!fiscalProfile || !facturapiConfigured}
                                                        onClick={() => openStampModal(p)}
                                                        className="bg-[#FF6B52] hover:bg-[#F0563C] text-white text-xs"
                                                    >
                                                        Facturar ahora
                                                    </Button>
                                                ) : (
                                                    <Badge variant="outline" className="text-xs text-neutral-500">
                                                        Mes cerrado — Solicitar en Soporte
                                                    </Badge>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                {/* Historial de Facturas */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-bold">Mis Facturas Emitidas (CFDI 4.0)</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {invoices.length === 0 ? (
                            <p className="text-sm text-neutral-500 py-6 text-center">Aún no has generado facturas.</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Folio Fiscal (UUID)</TableHead>
                                        <TableHead>Concepto</TableHead>
                                        <TableHead>Total</TableHead>
                                        <TableHead>Estatus</TableHead>
                                        <TableHead className="text-right">Descargas</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {invoices.map((inv) => (
                                        <TableRow key={inv.id}>
                                            <TableCell>
                                                <div className="font-mono text-xs font-bold">{inv.uuid || `ID #${inv.id}`}</div>
                                                <div className="text-[11px] text-neutral-400">{inv.stamped_at}</div>
                                            </TableCell>
                                            <TableCell className="text-xs max-w-xs truncate" title={inv.concept_description}>
                                                {inv.concept_description}
                                            </TableCell>
                                            <TableCell className="font-bold text-sm">${inv.total.toFixed(2)}</TableCell>
                                            <TableCell>
                                                <Badge className={inv.status === 'canceled' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'}>
                                                    {inv.status === 'canceled' ? 'Cancelada' : 'Vigente'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex items-center justify-end gap-1.5">
                                                    <Button asChild size="sm" variant="outline" className="h-8 px-2.5 text-xs gap-1">
                                                        <a href={`/alumno/facturacion/${inv.id}/pdf`} target="_blank" rel="noopener noreferrer">
                                                            <FileText className="w-3.5 h-3.5 text-red-600" /> PDF
                                                        </a>
                                                    </Button>
                                                    <Button asChild size="sm" variant="outline" className="h-8 px-2.5 text-xs gap-1">
                                                        <a href={`/alumno/facturacion/${inv.id}/xml`}>
                                                            <FileCode2 className="w-3.5 h-3.5 text-blue-600" /> XML
                                                        </a>
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog open={Boolean(selectedPurchase)} onOpenChange={(open) => !open && setSelectedPurchase(null)}>
                <DialogContent>
                    <form onSubmit={handleStampSubmit}>
                        <DialogHeader>
                            <DialogTitle>Confirmar Factura CFDI 4.0</DialogTitle>
                            <DialogDescription>
                                Se timbrará tu factura ante el SAT con tu Perfil Fiscal guardado ({fiscalProfile?.rfc}).
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-4 text-sm">
                            <div className="rounded-lg bg-neutral-50 p-3 border text-xs space-y-1">
                                <div className="font-bold text-neutral-900">{selectedPurchase?.title}</div>
                                <div className="text-neutral-600">Total (IVA 16% incluido): <strong>${selectedPurchase?.amount.toFixed(2)} MXN</strong></div>
                            </div>

                            <div className="space-y-1.5">
                                <Label>Uso de CFDI</Label>
                                <select
                                    value={stampForm.data.cfdi_use}
                                    onChange={(e) => stampForm.setData('cfdi_use', e.target.value)}
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                >
                                    {catalogs.usos.map((u) => (
                                        <option key={u.code} value={u.code}>{u.label}</option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1.5">
                                <Label>Forma de Pago</Label>
                                <select
                                    value={stampForm.data.payment_form}
                                    onChange={(e) => stampForm.setData('payment_form', e.target.value)}
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                >
                                    {catalogs.formas_pago.map((f) => (
                                        <option key={f.code} value={f.code}>{f.label}</option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1.5">
                                <Label>Correo de envío</Label>
                                <Input
                                    type="email"
                                    value={stampForm.data.email}
                                    onChange={(e) => stampForm.setData('email', e.target.value)}
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setSelectedPurchase(null)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={stampForm.processing} className="bg-[#FF6B52] hover:bg-[#F0563C] text-white">
                                {stampForm.processing ? 'Timbrando...' : 'Timbrar Factura'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

StudentBillingIndex.layout = (page: React.ReactNode) => (
    <AppLayout breadcrumbs={[{ title: 'Mis Compras y Facturas', href: '/alumno/facturacion' }]}>
        {page}
    </AppLayout>
);
