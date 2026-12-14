import React, { useState } from 'react';
import { Head, useForm, router, Link, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Award, Search, Trash2, Eye, PlusCircle, CheckCircle2, AlertCircle, ExternalLink, RefreshCw, FileCheck2 } from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { 
    Dialog, 
    DialogContent, 
    DialogHeader, 
    DialogTitle, 
    DialogDescription,
    DialogFooter
} from '@/components/ui/dialog';

interface Certificate {
    id: number;
    student_name: string;
    student_email: string;
    course_title: string;
    cohort_id: string;
    validation_code: string;
    issue_date: string;
}

interface Cohort {
    id: number;
    title: string;
    instructor_name?: string | null;
}

interface Props {
    certificates: {
        data: Certificate[];
        links: Array<{
            url: string | null;
            label: string;
            active: boolean;
        }>;
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: {
        search?: string;
    };
    cohorts: Cohort[];
}

export default function CertificatesIndex({ certificates, filters, cohorts }: Props) {
    const { props } = usePage();
    const flash = (props as any).flash as { success?: string | null; error?: string | null } | undefined;
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [isEmitModalOpen, setIsEmitModalOpen] = useState(false);

    // Vista previa en vivo
    const [isPreviewModalOpen, setIsPreviewModalOpen] = useState(false);
    const [previewCertificateId, setPreviewCertificateId] = useState<number | null>(null);
    const [previewCohortId, setPreviewCohortId] = useState<string>('');
    const [previewStudentName, setPreviewStudentName] = useState<string>('Dra. María Fernanda López Hernández');
    const [activePreviewUrl, setActivePreviewUrl] = useState<string>('/admin/certificates/preview');

    const buildTemplatePreviewUrl = (cohortId: string, studentName: string) => {
        const params = new URLSearchParams();
        if (cohortId) {
            params.set('curso_programado_id', cohortId);
        }
        if (studentName.trim()) {
            params.set('student_name', studentName.trim());
        }
        const query = params.toString();
        return query ? `/admin/certificates/preview?${query}` : '/admin/certificates/preview';
    };

    const openTemplatePreview = (cohortId = '') => {
        setPreviewCertificateId(null);
        setPreviewCohortId(cohortId);
        setActivePreviewUrl(buildTemplatePreviewUrl(cohortId, previewStudentName));
        setIsPreviewModalOpen(true);
    };

    const openCertificatePreview = (certId: number) => {
        setPreviewCertificateId(certId);
        setActivePreviewUrl(`/admin/certificates/preview?certificate_id=${certId}`);
        setIsPreviewModalOpen(true);
    };

    const refreshTemplatePreview = () => {
        setActivePreviewUrl(buildTemplatePreviewUrl(previewCohortId, previewStudentName));
    };

    const { data, setData, post, processing, reset, errors } = useForm({
        curso_programado_id: '',
        user_id: ''
    });

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/certificates', { search: searchTerm }, { preserveState: true });
    };

    const handleEmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/certificates/emit', {
            onSuccess: () => {
                setIsEmitModalOpen(false);
                reset();
            }
        });
    };

    const revokeCertificate = (id: number) => {
        if (confirm('¿Estás seguro de que deseas revocar y eliminar este certificado? Esta acción no se puede deshacer.')) {
            router.delete(`/admin/certificates/${id}`);
        }
    };

    return (
        <>
            <Head title="Gestor de Certificados" />

            <div className="w-full space-y-5 p-4 sm:p-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#101E33] dark:text-neutral-100 flex items-center gap-2">
                            <Award className="w-6 h-6 text-blue-600 shrink-0" />
                            Certificados Emitidos
                        </h1>
                        <p className="text-xs sm:text-sm text-neutral-500 mt-0.5">
                            Gestión, consulta y emisión de certificados ({certificates?.total || 0} en total).
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => openTemplatePreview('')}
                            className="h-9 rounded-lg border-[#101E33]/25 text-[#101E33] hover:bg-[#101E33]/5 px-4 text-xs sm:text-sm font-semibold gap-2"
                        >
                            <FileCheck2 className="w-4 h-4 text-[#FF6B52]" />
                            Vista Previa del Certificado
                        </Button>
                        <Button
                            size="sm"
                            onClick={() => setIsEmitModalOpen(true)}
                            className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white px-4 text-xs sm:text-sm font-semibold shadow-xs gap-2"
                        >
                            <PlusCircle className="w-4 h-4" />
                            Emitir Certificados
                        </Button>
                    </div>
                </div>

                {flash?.success && (
                    <div className="flex items-center gap-2.5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-medium">
                        <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {flash?.error && (
                    <div className="flex items-center gap-2.5 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs sm:text-sm font-medium">
                        <AlertCircle className="w-4 h-4 text-red-600 shrink-0" />
                        <span>{flash.error}</span>
                    </div>
                )}

                {/* Search Bar */}
                <form onSubmit={handleSearch} className="flex w-full max-w-md gap-2">
                    <div className="relative flex-1">
                        <Search className="w-4 h-4 absolute left-3 top-2.5 text-neutral-400" />
                        <Input
                            placeholder="Buscar por alumno, email o folio..."
                            className="h-9 pl-9 rounded-lg"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                        />
                    </div>
                    <Button type="submit" variant="secondary" size="sm" className="h-9 rounded-lg">
                        Buscar
                    </Button>
                    {filters.search && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-9 rounded-lg"
                            onClick={() => {
                                setSearchTerm('');
                                router.get('/admin/certificates');
                            }}
                        >
                            Limpiar
                        </Button>
                    )}
                </form>

                {/* Mobile Cards */}
                <div className="space-y-3 md:hidden">
                    {!certificates?.data || certificates.data.length === 0 ? (
                        <div className="rounded-xl border border-neutral-200/80 bg-white p-8 text-center text-xs text-neutral-500 dark:border-neutral-800 dark:bg-neutral-900">
                            No se encontraron certificados.
                        </div>
                    ) : (
                        certificates.data.map((cert) => (
                            <div
                                key={cert.id}
                                className="rounded-xl border border-neutral-200/80 bg-white p-4 shadow-xs space-y-2.5 dark:border-neutral-800 dark:bg-neutral-900"
                            >
                                <div>
                                    <div className="font-semibold text-sm text-[#101E33] dark:text-neutral-100">{cert.student_name}</div>
                                    <div className="text-xs text-neutral-500">{cert.student_email}</div>
                                </div>
                                <div className="text-xs text-neutral-600 dark:text-neutral-300">
                                    <div className="font-medium">{cert.course_title}</div>
                                    <div className="text-neutral-400">Cohorte: {cert.cohort_id} · Folio: <span className="font-mono font-semibold">{cert.validation_code}</span> ({cert.issue_date})</div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-neutral-100 dark:border-neutral-800">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="h-8 rounded-lg px-2.5 gap-1.5 text-xs text-[#101E33] border-[#101E33]/25"
                                        onClick={() => openCertificatePreview(cert.id)}
                                    >
                                        <Eye className="w-3.5 h-3.5" /> Vista Previa
                                    </Button>
                                    <Button asChild size="sm" variant="outline" className="h-8 rounded-lg px-2.5 gap-1.5 text-xs text-blue-600 border-blue-200">
                                        <a href={`/admin/certificates/${cert.id}/download`} target="_blank" rel="noopener noreferrer">
                                            <ExternalLink className="w-3.5 h-3.5" /> PDF
                                        </a>
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="h-8 rounded-lg px-2.5 gap-1.5 text-xs text-red-600 border-red-200"
                                        onClick={() => revokeCertificate(cert.id)}
                                    >
                                        <Trash2 className="w-3.5 h-3.5" /> Revocar
                                    </Button>
                                </div>
                            </div>
                        ))
                    )}
                </div>

                <Card className="hidden md:block rounded-xl border-neutral-200/80 dark:border-neutral-800 shadow-xs overflow-hidden">
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-neutral-50/70 dark:bg-neutral-900/50">
                                <TableHead>Alumno</TableHead>
                                <TableHead>Curso / Cohorte</TableHead>
                                <TableHead>Folio / Emisión</TableHead>
                                <TableHead className="text-right">Acciones</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {!certificates?.data || certificates.data.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={4} className="text-center py-12 text-neutral-400">
                                        No se encontraron certificados.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                certificates.data.map((cert) => (
                                    <TableRow key={cert.id}>
                                        <TableCell>
                                            <div className="font-medium text-sm text-neutral-900 dark:text-neutral-100">{cert.student_name}</div>
                                            <div className="text-xs text-neutral-500">{cert.student_email}</div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="text-sm text-neutral-900 line-clamp-1" title={cert.course_title}>{cert.course_title}</div>
                                            <div className="text-xs text-neutral-500">Cohorte: {cert.cohort_id}</div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="text-sm font-mono font-bold text-neutral-900">{cert.validation_code}</div>
                                            <div className="text-xs text-neutral-500">{cert.issue_date}</div>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 px-2.5 gap-1.5 text-[#101E33] hover:bg-[#101E33]/5 border-[#101E33]/25"
                                                    onClick={() => openCertificatePreview(cert.id)}
                                                >
                                                    <Eye className="w-4 h-4" />
                                                    <span className="hidden xl:inline text-[10px] font-bold uppercase tracking-widest">Vista Previa</span>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 px-2.5 gap-1.5 text-blue-600 hover:text-blue-700 border-blue-200 hover:bg-blue-50"
                                                >
                                                    <a href={`/admin/certificates/${cert.id}/download`} target="_blank" rel="noopener noreferrer">
                                                        <ExternalLink className="w-4 h-4" />
                                                        <span className="hidden xl:inline text-[10px] font-bold uppercase tracking-widest">PDF</span>
                                                    </a>
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 px-2.5 gap-1.5 text-red-600 hover:text-red-700 border-red-200 hover:bg-red-50"
                                                    onClick={() => revokeCertificate(cert.id)}
                                                >
                                                    <Trash2 className="w-4 h-4" />
                                                    <span className="hidden xl:inline text-[10px] font-bold uppercase tracking-widest">Revocar</span>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>

                    {/* Pagination */}
                    {certificates?.links && certificates.links.length > 3 && (
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-3 border-t border-neutral-100 dark:border-neutral-800 bg-neutral-50/50 dark:bg-neutral-900/50">
                            <span className="text-xs text-neutral-500">
                                Página {certificates.current_page} de {certificates.last_page}
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {certificates.links.map((link, idx) => (
                                    <Button
                                        key={idx}
                                        asChild={Boolean(link.url)}
                                        disabled={!link.url}
                                        variant={link.active ? 'default' : 'outline'}
                                        size="sm"
                                        className={`h-8 px-2.5 text-xs ${link.active ? 'bg-[#101E33] text-white' : ''}`}
                                    >
                                        {link.url ? (
                                            <Link
                                                href={link.url}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        ) : (
                                            <span dangerouslySetInnerHTML={{ __html: link.label }} />
                                        )}
                                    </Button>
                                ))}
                            </div>
                        </div>
                    )}
                </Card>

                {/* Mobile Pagination */}
                {certificates?.links && certificates.links.length > 3 && (
                    <div className="flex md:hidden flex-col gap-2 items-center rounded-xl border border-neutral-200/80 bg-white p-3 dark:border-neutral-800 dark:bg-neutral-900">
                        <span className="text-xs text-neutral-500">
                            Página {certificates.current_page} de {certificates.last_page}
                        </span>
                        <div className="flex flex-wrap justify-center gap-1">
                            {certificates.links.map((link, idx) => (
                                <Button
                                    key={idx}
                                    asChild={Boolean(link.url)}
                                    disabled={!link.url}
                                    variant={link.active ? 'default' : 'outline'}
                                    size="sm"
                                    className={`h-8 px-2.5 text-xs ${link.active ? 'bg-[#101E33] text-white' : ''}`}
                                >
                                    {link.url ? (
                                        <Link
                                            href={link.url}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ) : (
                                        <span dangerouslySetInnerHTML={{ __html: link.label }} />
                                    )}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}
            </div>

            <Dialog open={isEmitModalOpen} onOpenChange={setIsEmitModalOpen}>
                <DialogContent>
                    <form onSubmit={handleEmit}>
                        <DialogHeader>
                            <DialogTitle>Emitir Certificados Manualmente</DialogTitle>
                            <DialogDescription>
                                Selecciona la cohorte para la cual deseas emitir los certificados. El sistema emitirá certificados automáticamente para todos los alumnos aprobados en dicha cohorte que aún no tengan uno.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-1">
                                    Cohorte / Curso Programado <span className="text-red-500">*</span>
                                </label>
                                <select
                                    value={data.curso_programado_id}
                                    onChange={e => setData('curso_programado_id', e.target.value)}
                                    className="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm rounded-md"
                                    required
                                >
                                    <option value="">Seleccione una cohorte...</option>
                                    {cohorts.map(c => (
                                        <option key={c.id} value={c.id}>{c.title}</option>
                                    ))}
                                </select>
                                {errors.curso_programado_id && (
                                    <p className="mt-1 text-sm text-red-600">{errors.curso_programado_id}</p>
                                )}
                            </div>

                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-1">
                                    Alumno específico (Opcional)
                                </label>
                                <Input
                                    type="text"
                                    value={data.user_id}
                                    onChange={e => setData('user_id', e.target.value)}
                                    placeholder="ID del usuario (Dejar en blanco para toda la cohorte)"
                                />
                                {errors.user_id && (
                                    <p className="mt-1 text-sm text-red-600">{errors.user_id}</p>
                                )}
                            </div>
                        </div>

                        <DialogFooter className="flex-wrap gap-2">
                            {data.curso_programado_id && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="gap-1.5 text-[#101E33] border-[#101E33]/25 mr-auto"
                                    onClick={() => {
                                        const selected = data.curso_programado_id;
                                        setIsEmitModalOpen(false);
                                        openTemplatePreview(selected);
                                    }}
                                >
                                    <Eye className="w-4 h-4" />
                                    Previsualizar diseño
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsEmitModalOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold"
                            >
                                {processing ? 'Procesando...' : 'Emitir Certificados'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal de Vista Previa del Certificado PDF */}
            <Dialog open={isPreviewModalOpen} onOpenChange={setIsPreviewModalOpen}>
                <DialogContent className="sm:max-w-5xl w-[95vw]">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-[#101E33]">
                            <FileCheck2 className="w-5 h-5 text-[#FF6B52]" />
                            {previewCertificateId
                                ? 'Vista Previa de Certificado Emitido'
                                : 'Vista Previa del Diseño Oficial de Certificado'}
                        </DialogTitle>
                        <DialogDescription>
                            {previewCertificateId
                                ? 'Previsualización exacta del documento PDF oficial emitido para el alumno.'
                                : 'Visualiza cómo lucirá el certificado oficial Sapius antes de emitirlo. Puedes probar con cualquier cohorte o nombre de muestra.'}
                        </DialogDescription>
                    </DialogHeader>

                    {!previewCertificateId && (
                        <div className="grid grid-cols-1 md:grid-cols-12 gap-3 bg-neutral-50 border border-neutral-200/80 rounded-xl p-3">
                            <div className="md:col-span-5">
                                <label className="block text-xs font-semibold text-neutral-700 mb-1">
                                    Cohorte / Curso a simular
                                </label>
                                <select
                                    value={previewCohortId}
                                    onChange={(e) => {
                                        const nextCohortId = e.target.value;
                                        setPreviewCohortId(nextCohortId);
                                        setActivePreviewUrl(buildTemplatePreviewUrl(nextCohortId, previewStudentName));
                                    }}
                                    className="h-9 w-full rounded-lg border border-neutral-300 bg-white px-2.5 text-xs text-neutral-900 focus:outline-none focus:ring-2 focus:ring-[#101E33]/20"
                                >
                                    <option value="">Ejemplo institucional Sapius (EGEL Plus Medicina)</option>
                                    {cohorts.map((c) => (
                                        <option key={c.id} value={String(c.id)}>
                                            {c.title}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="md:col-span-5">
                                <label className="block text-xs font-semibold text-neutral-700 mb-1">
                                    Nombre de alumno de muestra
                                </label>
                                <Input
                                    value={previewStudentName}
                                    onChange={(e) => setPreviewStudentName(e.target.value)}
                                    placeholder="Nombre completo del alumno..."
                                    className="h-9 text-xs rounded-lg bg-white"
                                />
                            </div>
                            <div className="md:col-span-2 flex items-end">
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={refreshTemplatePreview}
                                    className="w-full h-9 rounded-lg bg-[#101E33] hover:bg-[#192B47] text-white text-xs font-semibold gap-1.5"
                                >
                                    <RefreshCw className="w-3.5 h-3.5" />
                                    Actualizar
                                </Button>
                            </div>
                        </div>
                    )}

                    <div className="w-full">
                        <iframe
                            key={activePreviewUrl}
                            src={activePreviewUrl}
                            title="Vista previa del certificado Sapius"
                            className="w-full h-[62vh] min-h-[420px] rounded-xl border border-neutral-200 bg-neutral-100"
                        />
                    </div>

                    <DialogFooter className="flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            asChild
                            className="gap-1.5"
                        >
                            <a href={activePreviewUrl} target="_blank" rel="noopener noreferrer">
                                <ExternalLink className="w-4 h-4" />
                                Abrir PDF en pestaña nueva
                            </a>
                        </Button>
                        <Button
                            type="button"
                            onClick={() => setIsPreviewModalOpen(false)}
                            className="bg-[#FF6B52] hover:bg-[#F0563C] text-white"
                        >
                            Cerrar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

CertificatesIndex.layout = (page: React.ReactNode) => (
    <AppLayout breadcrumbs={[{ title: 'Gestor de Certificados', href: '/admin/certificates' }]}>
        {page}
    </AppLayout>
);
