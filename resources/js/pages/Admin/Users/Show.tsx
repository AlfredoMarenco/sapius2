import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Shield, AlertTriangle, Keyboard, MapPin, History, Trash2, ReceiptText, Download } from 'lucide-react';
import { useState } from 'react';
import PermanentDeleteUserDialog, { type UserDeletionSummary } from '@/components/admin/PermanentDeleteUserDialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type AdminStrikeItem, splitComboKeys } from '@/lib/strike-details';

interface UserDetailProps {
    user: {
        id: number;
        name: string;
        username: string;
        email: string;
        phone: string | null;
        folio: string | null;
        university: string | null;
        specialty: string | null;
        role: string;
        is_active: boolean;
        is_validated: boolean;
        is_blocked: boolean;
        strikes: number;
        created_at: string;
    };
    enrollments: Array<{
        id: number;
        course_title: string;
        status: string;
        created_at: string;
    }>;
    strikeHistory?: AdminStrikeItem[];
    deletionSummary?: UserDeletionSummary | null;
    fiscalProfile?: {
        person_type: string;
        rfc: string;
        legal_name: string;
        tax_regime: string;
        postal_code: string;
        default_cfdi_use: string;
        default_payment_form: string;
        billing_email: string;
        has_constancia: boolean;
    } | null;
    satInvoices?: Array<{
        id: number;
        uuid: string | null;
        status: string;
        total: number;
        concept_description: string;
        stamped_at: string | null;
    }>;
}

export default function UserShow({ user, enrollments = [], strikeHistory = [], deletionSummary = null, fiscalProfile = null, satInvoices = [] }: UserDetailProps) {
    const [strikeFilter, setStrikeFilter] = useState<'all' | 'retro' | 'capture' | 'keys'>('all');
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);

    const filteredStrikes = strikeHistory.filter((item) => {
        if (strikeFilter === 'retro') return item.grave_block || item.feedback_mode;
        if (strikeFilter === 'capture') {
            const a = item.action.toLowerCase();
            return a.includes('devtools') || a.includes('f12') || a.includes('print') || a.includes('screenshot') || a.includes('snipping') || a.includes('capture');
        }
        if (strikeFilter === 'keys') {
            return Boolean(item.combo || item.key || item.code);
        }
        return true;
    });
    return (
        <>
            <Head title={`Expediente: ${user.name}`} />

            <div className="w-full p-4 sm:p-6 lg:p-8 space-y-6">
                <div className="flex items-center justify-between">
                    <Button asChild variant="ghost" size="sm" className="text-neutral-600 dark:text-neutral-400 hover:text-neutral-900">
                        <Link href="/admin/users">
                            <ArrowLeft className="w-4 h-4 mr-1.5" /> Volver a Lista de Usuarios
                        </Link>
                    </Button>
                    <div className="flex items-center gap-2">
                        <Badge variant="outline" className="text-xs">ID #{user.id}</Badge>
                        <Badge className={`capitalize ${user.role === 'admin' ? 'bg-[#101E33] text-white' : 'bg-blue-600 text-white'}`}>
                            {user.role}
                        </Badge>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    {/* User Profile Card (4 cols en lg/xl) */}
                    <Card className="lg:col-span-4 p-6 space-y-6 border-neutral-200/80 dark:border-neutral-800 shadow-sm">
                        <div className="flex flex-col items-center text-center">
                            <div className="w-24 h-24 rounded-2xl bg-gradient-to-br from-[#101E33] to-[#192B47] text-white flex items-center justify-center text-3xl font-black mb-3 shadow-md border-2 border-white/20">
                                {user.name.charAt(0)}
                            </div>
                            <h2 className="text-xl font-bold text-[#101E33] dark:text-neutral-100">{user.name}</h2>
                            <p className="text-xs font-semibold text-neutral-400">@{user.username}</p>
                            <div className="mt-2 flex items-center gap-2">
                                <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold ${
                                    user.is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200'
                                }`}>
                                    <span className={`size-1.5 rounded-full ${user.is_active ? 'bg-emerald-500' : 'bg-red-500'}`} />
                                    {user.is_active ? 'Usuario Activo' : 'Inactivo'}
                                </span>
                                <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold ${
                                    user.is_validated ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-amber-50 text-amber-700 border border-amber-200'
                                }`}>
                                    {user.is_validated ? 'Validado' : 'Sin Validar'}
                                </span>
                            </div>
                        </div>

                        <Separator />

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-4 text-xs">
                            <div className="p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border border-slate-100 dark:border-neutral-800">
                                <span className="text-slate-400 block font-medium">Correo Electrónico</span>
                                <span className="font-bold text-slate-800 dark:text-neutral-200 break-all">{user.email}</span>
                            </div>
                            <div className="p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border border-slate-100 dark:border-neutral-800">
                                <span className="text-slate-400 block font-medium">Teléfono / WhatsApp</span>
                                <span className="font-bold text-slate-800 dark:text-neutral-200">{user.phone || 'No especificado'}</span>
                            </div>
                            <div className="p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border border-slate-100 dark:border-neutral-800">
                                <span className="text-slate-400 block font-medium">Folio CENEVAL</span>
                                <span className="font-bold text-slate-800 dark:text-neutral-200">{user.folio || 'N/A'}</span>
                            </div>
                            <div className="p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border border-slate-100 dark:border-neutral-800">
                                <span className="text-slate-400 block font-medium">Universidad</span>
                                <span className="font-bold text-slate-800 dark:text-neutral-200">{user.university || 'N/A'}</span>
                            </div>
                            <div className="p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border border-slate-100 dark:border-neutral-800">
                                <span className="text-slate-400 block font-medium">Especialidad</span>
                                <span className="font-bold text-slate-800 dark:text-neutral-200">{user.specialty || 'N/A'}</span>
                            </div>
                            <div className="p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border border-slate-100 dark:border-neutral-800">
                                <span className="text-slate-400 block font-medium">Fecha de Registro</span>
                                <span className="font-bold text-slate-800 dark:text-neutral-200">{user.created_at}</span>
                            </div>
                        </div>
                    </Card>

                    {/* Enrollments & Activity (8 cols en lg/xl) */}
                    <div className="lg:col-span-8 space-y-6">

                        {/* Security Card */}
                        <Card className="border-neutral-200/80 dark:border-neutral-800 shadow-sm">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-lg font-bold flex items-center gap-2 text-[#101E33] dark:text-neutral-100">
                                    <Shield className="w-5 h-5 text-[#FF6B52]" />
                                    Seguridad y Protección de Contenido (Anti-Cheat)
                                </CardTitle>
                                <CardDescription>Monitoreo en tiempo real de strikes y estado de sesión en Electron</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-slate-50 dark:bg-neutral-900 rounded-2xl border border-slate-100 dark:border-neutral-800">
                                    <div>
                                        <p className="font-bold text-slate-900 dark:text-neutral-100 mb-1">
                                            Nivel de Infracciones Acumuladas
                                        </p>
                                        <p className="text-xs text-slate-500 leading-relaxed max-w-xl">
                                            Infracciones por atajos bloqueados, capturas de pantalla o apertura de DevTools. Al alcanzar 100 puntos, la cuenta se bloquea automáticamente.
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2 self-start sm:self-auto shrink-0">
                                        <div className={`flex items-center justify-center min-w-14 h-11 px-3.5 rounded-xl font-black text-lg shadow-xs ${
                                            user.strikes >= 100 ? 'bg-red-100 text-red-700 border border-red-300' :
                                            user.strikes >= 50 ? 'bg-orange-100 text-orange-700 border border-orange-300' :
                                            user.strikes > 0 ? 'bg-amber-100 text-amber-700 border border-amber-300' :
                                            'bg-emerald-100 text-emerald-700 border border-emerald-300'
                                        }`}>
                                            {user.strikes}
                                        </div>
                                        <span className="text-slate-400 font-bold text-xs whitespace-nowrap">/ 100 pts</span>
                                    </div>
                                </div>

                                {user.is_blocked && (
                                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-900/50 rounded-2xl">
                                        <div className="flex items-start gap-3">
                                            <AlertTriangle className="w-5 h-5 text-red-600 mt-0.5 shrink-0" />
                                            <div>
                                                <h4 className="font-bold text-red-800 dark:text-red-400">Cuenta Bloqueada por Seguridad</h4>
                                                <p className="text-xs text-red-700/90 dark:text-red-300/80 mt-1">
                                                    El usuario excedió el límite de strikes y el sistema Anti-Cheat ha cerrado su sesión automáticamente.
                                                </p>
                                            </div>
                                        </div>
                                        <Button 
                                            variant="destructive"
                                            className="shrink-0 self-start sm:self-auto font-bold rounded-xl"
                                            onClick={() => {
                                                if(confirm('¿Estás seguro de desbloquear la cuenta de este usuario? Sus strikes regresarán a 0.')) {
                                                    router.post(`/admin/users/${user.id}/unlock`);
                                                }
                                            }}
                                        >
                                            Desbloquear Cuenta
                                        </Button>
                                    </div>
                                )}

                                <Separator />

                                <div className="space-y-3">
                                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div className="flex items-center gap-2">
                                            <History className="w-4 h-4 text-[#101E33] dark:text-neutral-200" />
                                            <h4 className="text-sm font-bold text-[#101E33] dark:text-neutral-100">
                                                Historial Detallado de Strikes y Teclas ({strikeHistory.length})
                                            </h4>
                                        </div>
                                        {strikeHistory.length > 0 && (
                                            <div className="flex flex-wrap gap-1.5">
                                                {([
                                                    { id: 'all', label: 'Todos' },
                                                    { id: 'retro', label: 'Bloqueo Retro' },
                                                    { id: 'capture', label: 'Capturas / DevTools' },
                                                    { id: 'keys', label: 'Teclas' },
                                                ] as const).map((tab) => (
                                                    <Button
                                                        key={tab.id}
                                                        type="button"
                                                        size="sm"
                                                        variant={strikeFilter === tab.id ? 'default' : 'outline'}
                                                        className="h-7 px-2.5 text-[11px] rounded-lg"
                                                        onClick={() => setStrikeFilter(tab.id)}
                                                    >
                                                        {tab.label}
                                                    </Button>
                                                ))}
                                            </div>
                                        )}
                                    </div>

                                    {filteredStrikes.length === 0 ? (
                                        <div className="p-6 text-center rounded-2xl border border-dashed border-slate-200 dark:border-neutral-800 bg-slate-50/50 dark:bg-neutral-900/50">
                                            <p className="text-xs font-medium text-slate-500">
                                                {strikeHistory.length === 0
                                                    ? 'No hay infracciones o strikes registrados para este usuario.'
                                                    : 'No hay registros que coincidan con el filtro seleccionado.'}
                                            </p>
                                        </div>
                                    ) : (
                                        <div className="rounded-xl border border-slate-200/80 dark:border-neutral-800 overflow-x-auto">
                                            <Table>
                                                <TableHeader>
                                                    <TableRow className="bg-slate-50 dark:bg-neutral-900">
                                                        <TableHead className="text-[11px] font-bold whitespace-nowrap">Fecha / Hora</TableHead>
                                                        <TableHead className="text-[11px] font-bold">Tecla Presionada</TableHead>
                                                        <TableHead className="text-[11px] font-bold">Dónde ocurrió</TableHead>
                                                        <TableHead className="text-[11px] font-bold">Acción / Puntos / Entorno</TableHead>
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {filteredStrikes.map((item) => {
                                                        const keyParts = splitComboKeys(item.combo);
                                                        return (
                                                            <TableRow key={item.id} className="align-top">
                                                                <TableCell className="text-xs text-slate-600 dark:text-neutral-400 whitespace-nowrap">
                                                                    {item.created_at_formatted || item.created_at || '—'}
                                                                </TableCell>
                                                                <TableCell className="text-xs space-y-1.5 min-w-[160px]">
                                                                    {keyParts.length > 0 ? (
                                                                        <div className="flex flex-wrap items-center gap-1">
                                                                            {keyParts.map((k, idx) => (
                                                                                <span key={`${item.id}-k-${idx}`} className="inline-flex items-center gap-1">
                                                                                    {idx > 0 && <span className="text-slate-400 text-[10px]">+</span>}
                                                                                    <kbd className="rounded bg-slate-100 dark:bg-neutral-800 border border-slate-300 dark:border-neutral-700 px-1.5 py-0.5 font-mono text-[11px] font-bold text-slate-800 dark:text-neutral-100">
                                                                                        {k}
                                                                                    </kbd>
                                                                                </span>
                                                                            ))}
                                                                        </div>
                                                                    ) : (
                                                                        <span className="inline-flex items-center gap-1 text-slate-400">
                                                                            <Keyboard className="w-3.5 h-3.5" />
                                                                            Sin tecla registrada
                                                                        </span>
                                                                    )}
                                                                    {(item.code || item.key) && (
                                                                        <div className="font-mono text-[10px] text-slate-400">
                                                                            {[item.code ? `code: ${item.code}` : null, item.key ? `key: ${item.key}` : null].filter(Boolean).join(' · ')}
                                                                        </div>
                                                                    )}
                                                                </TableCell>
                                                                <TableCell className="text-xs space-y-1 min-w-[220px]">
                                                                    {item.screen && (
                                                                        <div className="flex items-center gap-1.5">
                                                                            <MapPin className="w-3 h-3 text-[#FF6B52] shrink-0" />
                                                                            <Badge variant="outline" className="text-[10px] font-semibold">
                                                                                {item.screen}
                                                                            </Badge>
                                                                        </div>
                                                                    )}
                                                                    {item.course && (
                                                                        <div className="font-semibold text-slate-800 dark:text-neutral-200">
                                                                            Curso: {item.course}
                                                                        </div>
                                                                    )}
                                                                    {item.resource && (
                                                                        <div className="text-slate-600 dark:text-neutral-300">
                                                                            Recurso: {item.resource}
                                                                        </div>
                                                                    )}
                                                                    {item.location_detail && (
                                                                        <div className="text-slate-500 dark:text-neutral-400">
                                                                            {item.location_detail}
                                                                        </div>
                                                                    )}
                                                                    {item.url && (
                                                                        <div className="font-mono text-[10px] text-slate-400 break-all">
                                                                            {item.url}
                                                                        </div>
                                                                    )}
                                                                    {!item.screen && !item.course && !item.resource && !item.url && (
                                                                        <span className="text-slate-400">Ubicación no capturada</span>
                                                                    )}
                                                                </TableCell>
                                                                <TableCell className="text-xs space-y-1.5 min-w-[210px]">
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        <Badge variant="destructive" className="text-[10px]">
                                                                            {item.action}
                                                                        </Badge>
                                                                        {item.grave_block && (
                                                                            <Badge className="bg-red-900 text-white text-[10px]">
                                                                                Bloqueo Retro
                                                                            </Badge>
                                                                        )}
                                                                        {item.points !== null && (
                                                                            <Badge variant="secondary" className="text-[10px] font-mono">
                                                                                +{item.points} pts{item.total_strikes !== null ? ` → ${item.total_strikes}/100` : ''}
                                                                            </Badge>
                                                                        )}
                                                                        {!item.is_structured && (
                                                                            <Badge variant="outline" className="text-[10px] text-slate-500">
                                                                                Registro histórico
                                                                            </Badge>
                                                                        )}
                                                                    </div>
                                                                    <p className="text-slate-600 dark:text-neutral-300 leading-snug">
                                                                        {item.summary}
                                                                    </p>
                                                                    {(item.source || item.client || item.os) && (
                                                                        <div className="text-[10px] text-slate-400 font-medium">
                                                                            {[
                                                                                item.source ? item.source.toUpperCase() : null,
                                                                                item.client,
                                                                                item.os,
                                                                            ].filter(Boolean).join(' · ')}
                                                                        </div>
                                                                    )}
                                                                </TableCell>
                                                            </TableRow>
                                                        );
                                                    })}
                                                </TableBody>
                                            </Table>
                                        </div>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Cursos e Inscripciones */}
                        <Card className="border-neutral-200/80 dark:border-neutral-800 shadow-sm">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-lg font-bold text-[#101E33] dark:text-neutral-100">
                                    Cursos y Cohortes Inscritas
                                </CardTitle>
                                <CardDescription>Historial de programas asignados, adquiridos o cursados</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {enrollments.length === 0 ? (
                                    <div className="p-8 text-center rounded-2xl border border-dashed border-slate-200 dark:border-neutral-800 bg-slate-50/50 dark:bg-neutral-900/50">
                                        <p className="text-sm font-semibold text-slate-500">
                                            El usuario no cuenta con inscripciones activas actualmente.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        {enrollments.map((e) => (
                                            <div
                                                key={e.id}
                                                className="flex flex-col justify-between p-4 rounded-2xl border border-slate-100 dark:border-neutral-800 bg-slate-50/60 dark:bg-neutral-900/60 hover:bg-white dark:hover:bg-neutral-900 transition-colors shadow-xs"
                                            >
                                                <div className="space-y-1">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="text-[11px] font-bold text-slate-400">Inscripción #{e.id}</span>
                                                        <Badge variant={e.status === 'si' ? 'default' : 'secondary'} className={e.status === 'si' ? 'bg-emerald-600' : 'bg-amber-500 text-white'}>
                                                            {e.status === 'si' ? 'Aprobado' : 'Pendiente'}
                                                        </Badge>
                                                    </div>
                                                    <h4 className="font-bold text-sm text-[#101E33] dark:text-neutral-100 line-clamp-2">
                                                        {e.course_title}
                                                    </h4>
                                                </div>
                                                <p className="text-[11px] text-slate-400 mt-3 pt-2 border-t border-slate-100 dark:border-neutral-800">
                                                    Inscrito: {e.created_at}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Perfil Fiscal SAT y Facturación */}
                        <Card className="border-neutral-200/80 dark:border-neutral-800 shadow-sm">
                            <CardHeader className="pb-3 flex flex-row items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="text-base font-bold flex items-center gap-2 text-[#101E33] dark:text-neutral-100">
                                        <ReceiptText className="w-4 h-4 text-[#FF6B52]" />
                                        Perfil Fiscal SAT y Facturación
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Datos fiscales guardados por el alumno para emitir CFDIs 4.0.
                                    </CardDescription>
                                </div>
                                <Button asChild size="sm" variant="outline" className="text-xs">
                                    <Link href="/admin/facturacion">Ir a Facturación SAT</Link>
                                </Button>
                            </CardHeader>
                            <CardContent className="space-y-3 text-xs">
                                {!fiscalProfile ? (
                                    <p className="text-neutral-500">El alumno aún no ha registrado su Perfil Fiscal SAT.</p>
                                ) : (
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 rounded-xl bg-slate-50 dark:bg-neutral-900 border">
                                        <div>
                                            <span className="text-slate-400 block">RFC</span>
                                            <span className="font-mono font-bold text-sm">{fiscalProfile.rfc}</span>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <span className="text-slate-400 block">Razón Social</span>
                                            <span className="font-bold">{fiscalProfile.legal_name}</span>
                                        </div>
                                        <div>
                                            <span className="text-slate-400 block">Régimen / C.P.</span>
                                            <span className="font-semibold">{fiscalProfile.tax_regime} · CP {fiscalProfile.postal_code}</span>
                                        </div>
                                        <div>
                                            <span className="text-slate-400 block">Uso CFDI / Forma</span>
                                            <span className="font-semibold">{fiscalProfile.default_cfdi_use} · {fiscalProfile.default_payment_form}</span>
                                        </div>
                                        {fiscalProfile.has_constancia && (
                                            <div className="flex items-end">
                                                <a
                                                    href={`/admin/users/${user.id}/fiscal-constancia`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-flex items-center gap-1 text-blue-600 hover:underline font-semibold"
                                                >
                                                    <Download className="w-3.5 h-3.5" /> Descargar Constancia PDF
                                                </a>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {satInvoices.length > 0 && (
                                    <div className="space-y-1.5 pt-2">
                                        <span className="font-semibold text-neutral-700 block">Facturas emitidas ({satInvoices.length}):</span>
                                        <div className="space-y-1">
                                            {satInvoices.map((inv) => (
                                                <div key={inv.id} className="flex items-center justify-between p-2 rounded-lg border text-xs">
                                                    <span className="font-mono">{inv.uuid || `ID #${inv.id}`} — ${inv.total.toFixed(2)}</span>
                                                    <a href={`/admin/facturacion/${inv.id}/pdf`} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline font-semibold">
                                                        Ver PDF
                                                    </a>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Zona de Peligro: Eliminación Definitiva (ARCO) */}
                        <Card className="border-red-200/80 dark:border-red-900/50 bg-red-50/30 dark:bg-red-950/10 shadow-sm">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base font-bold flex items-center gap-2 text-red-700 dark:text-red-400">
                                    <Trash2 className="w-4 h-4" />
                                    Zona de Peligro — Eliminación Definitiva (Derechos ARCO)
                                </CardTitle>
                                <CardDescription>
                                    Elimina permanentemente esta cuenta, sus datos personales y archivos asociados de la base de datos y el servidor.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <p className="text-xs text-neutral-600 dark:text-neutral-400">
                                    Esta acción es irreversible. Se puede enviar automáticamente el correo formal de confirmación ARCO al usuario.
                                </p>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    className="shrink-0 gap-1.5"
                                    onClick={() => setIsDeleteDialogOpen(true)}
                                >
                                    <Trash2 className="w-4 h-4" />
                                    Eliminar cuenta permanentemente
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>

            <PermanentDeleteUserDialog
                open={isDeleteDialogOpen}
                onOpenChange={setIsDeleteDialogOpen}
                user={user}
                initialSummary={deletionSummary}
            />
        </>
    );
}

UserShow.layout = (page: any) => (
    <AppLayout breadcrumbs={[
        { title: 'Panel de Control', href: '/admin' },
        { title: 'Usuarios', href: '/admin/users' },
        { title: 'Expediente', href: '#' },
    ]}>
        {page}
    </AppLayout>
);
