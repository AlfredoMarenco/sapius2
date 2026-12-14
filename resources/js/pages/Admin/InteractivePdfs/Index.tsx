import React, { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileText, Plus, Trash2, Layout, ArrowLeft, Pencil, Check, X, Users, Eye } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

export default function Index({ lesson, materials, routePrefix = '/admin', canManage = true }: any) {
    const courseId = lesson?.course?.id || lesson?.curso_id;
    const lessonTitle = lesson?.title || lesson?.titulo || 'Lección';
    const backHref = courseId
        ? routePrefix === '/instructor'
            ? `/instructor/cursos/${courseId}/builder`
            : `/admin/courses/${courseId}`
        : routePrefix === '/instructor'
          ? '/instructor/cursos'
          : '/admin/courses';

    const [submissionsPdf, setSubmissionsPdf] = useState<any | null>(null);

    const { data, setData, post, processing, errors, reset } = useForm({
        titulo: '',
        file: null as File | null,
        allow_download: false,
        leccion_id: lesson.id,
    });

    const [isUploading, setIsUploading] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editTitle, setEditTitle] = useState('');
    const [editAllowDownload, setEditAllowDownload] = useState(false);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/material-pdfs', {
            forceFormData: true,
            onSuccess: () => {
                reset();
                setIsUploading(false);
            },
            preserveScroll: true,
        });
    };

    const startEdit = (pdf: any) => {
        setEditingId(pdf.id);
        setEditTitle(pdf.titulo || '');
        setEditAllowDownload(Boolean(pdf.allow_download));
    };

    const saveEdit = (id: number) => {
        router.put(
            `/admin/material-pdfs/${id}`,
            {
                titulo: editTitle,
                allow_download: editAllowDownload,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditingId(null),
            },
        );
    };

    const handleDelete = (id: number) => {
        if (confirm('¿Estás seguro de eliminar este PDF interactivo? Todos los datos de los alumnos se perderán.')) {
            router.delete(`/admin/material-pdfs/${id}`, {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title={`PDFs Interactivos - ${lessonTitle}`} />

            <div className="p-6 w-full space-y-6">
                <div className="flex items-center justify-between">
                    <div>
                        <Link
                            href={backHref}
                            className="inline-flex items-center text-sm font-medium text-neutral-500 hover:text-neutral-700 mb-4 transition-colors"
                        >
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Volver al Curso
                        </Link>
                        <h1 className="text-3xl font-bold tracking-tight text-neutral-900 dark:text-neutral-100 flex items-center gap-2">
                            <FileText className="w-8 h-8 text-brand-blue" />
                            Materiales PDF Interactivos
                        </h1>
                        <p className="text-sm text-neutral-500 mt-1">
                            Lección / Módulo: {lessonTitle}
                        </p>
                    </div>
                    {canManage && (
                        <Button onClick={() => setIsUploading(!isUploading)} className="bg-brand-blue hover:bg-brand-blue/90">
                            {isUploading ? 'Cancelar' : <><Plus className="w-4 h-4 mr-2" /> Nuevo PDF</>}
                        </Button>
                    )}
                </div>

                {isUploading && (
                    <Card className="border-brand-blue/20 shadow-md bg-brand-blue/5">
                        <CardHeader className="pb-3 border-b border-brand-blue/10">
                            <CardTitle className="text-lg text-brand-blue">Subir nuevo PDF Interactivo</CardTitle>
                        </CardHeader>
                        <CardContent className="pt-4">
                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div className="space-y-2">
                                        <Label htmlFor="titulo">Título del Documento</Label>
                                        <Input
                                            id="titulo"
                                            value={data.titulo}
                                            onChange={(e) => setData('titulo', e.target.value)}
                                            required
                                        />
                                        {errors.titulo && <p className="text-red-500 text-xs">{errors.titulo}</p>}
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="file">Archivo PDF</Label>
                                        <Input
                                            id="file"
                                            type="file"
                                            accept=".pdf"
                                            onChange={(e) => setData('file', e.target.files ? e.target.files[0] : null)}
                                            required
                                        />
                                        {errors.file && <p className="text-red-500 text-xs">{errors.file}</p>}
                                    </div>
                                </div>
                                <div className="flex items-center space-x-2">
                                    <Switch
                                        id="allow_download"
                                        checked={data.allow_download}
                                        onCheckedChange={(checked) => setData('allow_download', checked)}
                                    />
                                    <Label htmlFor="allow_download">Permitir a los alumnos descargar el archivo original</Label>
                                </div>
                                <div className="flex justify-end pt-2">
                                    <Button type="submit" disabled={processing} className="bg-brand-navy hover:bg-brand-navy/90">
                                        Subir Archivo
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card className="border-neutral-200/80 shadow-sm overflow-hidden">
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-neutral-50/50">
                                <TableHead>Título</TableHead>
                                <TableHead>Archivo</TableHead>
                                <TableHead className="text-center">Permite Descarga</TableHead>
                                <TableHead className="text-center">Campos Configurados</TableHead>
                                <TableHead className="text-center">Entregas</TableHead>
                                <TableHead className="text-right">Acciones</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {materials.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={6} className="text-center py-8 text-neutral-400">
                                        No hay PDFs interactivos en esta lección.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                materials.map((pdf: any) => {
                                    const isEditing = editingId === pdf.id;
                                    const fieldsCount = Array.isArray(pdf.fields_config) ? pdf.fields_config.length : 0;

                                    return (
                                        <TableRow key={pdf.id}>
                                            <TableCell className="font-medium text-neutral-900">
                                                {isEditing ? (
                                                    <Input
                                                        value={editTitle}
                                                        onChange={(e) => setEditTitle(e.target.value)}
                                                        className="h-8 text-sm"
                                                    />
                                                ) : (
                                                    pdf.titulo
                                                )}
                                            </TableCell>
                                            <TableCell className="text-sm text-neutral-500 truncate max-w-[200px]" title={pdf.file_path}>
                                                {pdf.file_path}
                                            </TableCell>
                                            <TableCell className="text-center">
                                                {isEditing ? (
                                                    <div className="inline-flex items-center justify-center">
                                                        <Switch
                                                            checked={editAllowDownload}
                                                            onCheckedChange={setEditAllowDownload}
                                                        />
                                                    </div>
                                                ) : pdf.allow_download ? (
                                                    <span className="text-xs bg-emerald-100 text-emerald-800 px-2 py-1 rounded-full">Sí</span>
                                                ) : (
                                                    <span className="text-xs bg-neutral-100 text-neutral-600 px-2 py-1 rounded-full">No</span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-center font-mono text-xs text-brand-blue">
                                                {fieldsCount} campos
                                            </TableCell>
                                            <TableCell className="text-center">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => setSubmissionsPdf(pdf)}
                                                    className="text-xs"
                                                >
                                                    <Users className="w-3.5 h-3.5 mr-1" />
                                                    {(pdf.submissions || []).length} alumno(s)
                                                </Button>
                                            </TableCell>
                                            <TableCell className="text-right space-x-2">
                                                {isEditing ? (
                                                    <>
                                                        <Button size="icon" variant="ghost" className="text-emerald-600" onClick={() => saveEdit(pdf.id)}>
                                                            <Check className="w-4 h-4" />
                                                        </Button>
                                                        <Button size="icon" variant="ghost" className="text-neutral-500" onClick={() => setEditingId(null)}>
                                                            <X className="w-4 h-4" />
                                                        </Button>
                                                    </>
                                                ) : canManage ? (
                                                    <>
                                                        <Button size="icon" variant="ghost" className="text-neutral-600" onClick={() => startEdit(pdf)} title="Editar metadatos">
                                                            <Pencil className="w-4 h-4" />
                                                        </Button>
                                                        <Button asChild size="sm" variant="outline" className="text-xs border-brand-blue text-brand-blue hover:bg-brand-blue/10">
                                                            <Link href={`/admin/material-pdfs/${pdf.id}/edit`}>
                                                                <Layout className="w-4 h-4 mr-1" /> Editar Campos
                                                            </Link>
                                                        </Button>
                                                        <Button size="icon" variant="ghost" className="text-red-500 hover:text-red-700 hover:bg-red-50" onClick={() => handleDelete(pdf.id)}>
                                                            <Trash2 className="w-4 h-4" />
                                                        </Button>
                                                    </>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => setSubmissionsPdf(pdf)}
                                                        className="text-xs border-brand-blue text-brand-blue hover:bg-brand-blue/10"
                                                    >
                                                        <Eye className="w-3.5 h-3.5 mr-1" /> Revisar Entregas
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })
                            )}
                        </TableBody>
                    </Table>
                </Card>

                {submissionsPdf && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                        <div className="w-full max-w-lg rounded-xl border dark:border-neutral-800 bg-white dark:bg-neutral-900 p-6 shadow-xl space-y-4">
                            <div className="flex items-center justify-between border-b dark:border-neutral-800 pb-3">
                                <div>
                                    <h3 className="text-base font-bold text-neutral-900 dark:text-neutral-100">Entregas de Alumnos</h3>
                                    <p className="text-xs text-neutral-500 dark:text-neutral-400">{submissionsPdf.titulo}</p>
                                </div>
                                <Button type="button" variant="ghost" size="icon" onClick={() => setSubmissionsPdf(null)}>
                                    <X className="w-4 h-4" />
                                </Button>
                            </div>

                            {(submissionsPdf.submissions || []).length === 0 ? (
                                <p className="py-6 text-center text-sm text-neutral-500">
                                    Ningún alumno ha guardado respuestas en este PDF todavía.
                                </p>
                            ) : (
                                <div className="max-h-72 overflow-y-auto divide-y rounded-lg border">
                                    {(submissionsPdf.submissions || []).map((sub: any) => {
                                        const backPath =
                                            typeof window !== 'undefined'
                                                ? `${window.location.pathname}${window.location.search}`
                                                : '';
                                        const reviewHref = `${routePrefix}/material-pdfs/${submissionsPdf.id}/review/${sub.user_id}${
                                            backPath ? `?back=${encodeURIComponent(backPath)}` : ''
                                        }`;
                                        return (
                                            <div key={sub.user_id} className="flex items-center justify-between gap-3 p-3">
                                                <div className="min-w-0">
                                                    <p className="text-sm font-semibold text-neutral-900 dark:text-neutral-100 truncate">{sub.student_name}</p>
                                                    <p className="text-xs text-neutral-500 dark:text-neutral-400 truncate">
                                                        {sub.student_email} {sub.updated_at ? `· ${sub.updated_at}` : ''}
                                                    </p>
                                                </div>
                                                <Button asChild size="sm" variant="outline" className="shrink-0 text-xs border-brand-blue text-brand-blue">
                                                    <Link href={reviewHref}>
                                                        <Eye className="w-3.5 h-3.5 mr-1" /> Revisar
                                                    </Link>
                                                </Button>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

Index.layout = (page: React.ReactNode) => (
    <AppLayout
        breadcrumbs={[
            { title: 'Panel de Control', href: '/admin' },
            { title: 'Cursos', href: '/admin/courses' },
            { title: 'PDFs Interactivos', href: '#' },
        ]}
    >
        {page}
    </AppLayout>
);
