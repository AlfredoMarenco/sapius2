import axios from 'axios';
import {
    AlertTriangle,
    CheckCircle2,
    Code,
    Copy,
    Download,
    History,
    Monitor,
    Save,
    Search,
    Send,
    Smartphone,
    UserCheck,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import RichTextEditor from '@/components/editor/RichTextEditor';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type {
    CommunicationLogItem,
    CommunicationTemplate,
    CommunicationVisualSetting,
    MailServiceStatus,
    StudentSearchResult,
    SystemEmailTemplateCandidate,
    TemplateVariableDef,
} from './types';
import { extractTemplateVariables, renderClientEmailHtml } from './types';

interface Props {
    templates: CommunicationTemplate[];
    systemTemplates?: SystemEmailTemplateCandidate[];
    initialSystemKey?: string | null;
    visualSettings: CommunicationVisualSetting;
    mailStatus: MailServiceStatus;
    builtInVariables: TemplateVariableDef[];
    selectedTemplate: CommunicationTemplate | null;
    loadedLog: CommunicationLogItem | null;
    onViewStudentHistory: (studentId: number, studentName: string) => void;
    onHistoryUpdated: () => void;
}

export function EmailGeneratorTab({
    templates,
    systemTemplates = [],
    initialSystemKey = null,
    visualSettings,
    mailStatus,
    builtInVariables,
    selectedTemplate,
    loadedLog,
    onViewStudentHistory,
    onHistoryUpdated,
}: Props) {
    const [studentQuery, setStudentQuery] = useState('');
    const [studentResults, setStudentResults] = useState<StudentSearchResult[]>([]);
    const [searchingStudents, setSearchingStudents] = useState(false);
    const [selectedStudent, setSelectedStudent] = useState<StudentSearchResult | null>(null);

    const [templateId, setTemplateId] = useState<string>('none');
    const [templateName, setTemplateName] = useState<string | null>(null);
    const [draftId, setDraftId] = useState<number | null>(null);

    const [recipientName, setRecipientName] = useState('');
    const [recipientEmail, setRecipientEmail] = useState('');
    const [subject, setSubject] = useState('');
    const [bodyHtml, setBodyHtml] = useState('<p></p>');
    const [variables, setVariables] = useState<Record<string, string>>({});
    const [variableDefs, setVariableDefs] = useState<TemplateVariableDef[]>([]);

    const [contentMode, setContentMode] = useState<'visual' | 'html'>('visual');
    const [previewMode, setPreviewMode] = useState<'desktop' | 'mobile'>('desktop');
    const [savingDraft, setSavingDraft] = useState(false);
    const [confirmSendOpen, setConfirmSendOpen] = useState(false);
    const [sending, setSending] = useState(false);

    useEffect(() => {
        if (!initialSystemKey || selectedTemplate || loadedLog) return;
        const synced = templates.find((t) => t.source_filename === `sistema:${initialSystemKey}`);
        if (synced) {
            setTemplateId(String(synced.id));
            setTemplateName(synced.name);
            setDraftId(null);
            setSubject(synced.subject);
            setBodyHtml(synced.body_html);
            setVariableDefs(
                extractTemplateVariables(synced.subject, synced.body_html, synced.variables ?? [], builtInVariables),
            );
            return;
        }
        const sys = systemTemplates.find((s) => s.system_key === initialSystemKey);
        if (!sys) return;
        setTemplateId(`sys:${sys.system_key}`);
        setTemplateName(`[Sistema] ${sys.name}`);
        setDraftId(null);
        setSubject(sys.subject);
        setBodyHtml(sys.body_html);
        setVariableDefs(
            extractTemplateVariables(sys.subject, sys.body_html, sys.variables ?? [], builtInVariables),
        );
    }, [initialSystemKey, templates, systemTemplates, selectedTemplate, loadedLog, builtInVariables]);

    useEffect(() => {
        if (!selectedTemplate) return;
        setTemplateId(String(selectedTemplate.id));
        setTemplateName(selectedTemplate.name);
        setDraftId(null);
        setSubject(selectedTemplate.subject);
        setBodyHtml(selectedTemplate.body_html);
        setVariableDefs(
            extractTemplateVariables(
                selectedTemplate.subject,
                selectedTemplate.body_html,
                selectedTemplate.variables ?? [],
                builtInVariables,
            ),
        );
    }, [selectedTemplate, builtInVariables]);

    useEffect(() => {
        if (!loadedLog) return;
        setDraftId(loadedLog.status === 'draft' ? loadedLog.id : null);
        setTemplateId(loadedLog.template_id ? String(loadedLog.template_id) : 'none');
        setTemplateName(loadedLog.template_name ?? null);
        setRecipientName(loadedLog.recipient_name);
        setRecipientEmail(loadedLog.recipient_email);
        setSubject(loadedLog.subject);
        setBodyHtml(loadedLog.body_html);
        setVariables(loadedLog.variables_payload ?? {});
        setVariableDefs(extractTemplateVariables(loadedLog.subject, loadedLog.body_html, [], builtInVariables));
        if (loadedLog.student_user_id) {
            setSelectedStudent({
                id: loadedLog.student_user_id,
                name: loadedLog.recipient_name,
                first_name: '',
                last_name: '',
                email: loadedLog.recipient_email,
                username: '',
                phone: '',
                folio: '',
                university: '',
                specialty: '',
                exam_date: '',
                course_name: '',
                variables: loadedLog.variables_payload ?? {},
            });
        }
    }, [loadedLog, builtInVariables]);

    useEffect(() => {
        const q = studentQuery.trim();
        if (q.length < 2) {
            setStudentResults([]);
            return;
        }
        const timer = setTimeout(async () => {
            setSearchingStudents(true);
            try {
                const res = await axios.get<StudentSearchResult[]>('/admin/comunicaciones/alumnos/buscar', {
                    params: { q },
                });
                setStudentResults(res.data);
            } catch {
                setStudentResults([]);
            } finally {
                setSearchingStudents(false);
            }
        }, 250);
        return () => clearTimeout(timer);
    }, [studentQuery]);

    const handleSelectStudent = (student: StudentSearchResult) => {
        setSelectedStudent(student);
        setRecipientName(student.name);
        setRecipientEmail(student.email);
        setVariables((prev) => ({
            ...prev,
            ...student.variables,
        }));
        setStudentQuery('');
        setStudentResults([]);
    };

    const handleSelectTemplate = (val: string) => {
        setTemplateId(val);
        if (val === 'none') {
            setTemplateName(null);
            return;
        }
        if (val.startsWith('sys:')) {
            const sysKey = val.slice(4);
            const sys = systemTemplates.find((s) => s.system_key === sysKey);
            if (!sys) return;
            setTemplateName(`[Sistema] ${sys.name}`);
            setSubject(sys.subject);
            setBodyHtml(sys.body_html);
            setVariableDefs(
                extractTemplateVariables(sys.subject, sys.body_html, sys.variables ?? [], builtInVariables),
            );
            return;
        }
        const found = templates.find((t) => String(t.id) === val);
        if (!found) return;
        setTemplateName(found.name);
        setSubject(found.subject);
        setBodyHtml(found.body_html);
        setVariableDefs(
            extractTemplateVariables(found.subject, found.body_html, found.variables ?? [], builtInVariables),
        );
    };

    const activeDefs = useMemo(
        () => extractTemplateVariables(subject, bodyHtml, variableDefs, builtInVariables),
        [subject, bodyHtml, variableDefs, builtInVariables],
    );

    const rendered = useMemo(
        () => renderClientEmailHtml(subject, bodyHtml, variables, visualSettings),
        [subject, bodyHtml, variables, visualSettings],
    );

    const missingRequired = useMemo(() => {
        const reqMissing = activeDefs
            .filter((d) => d.required && !(variables[d.key] ?? '').trim())
            .map((d) => d.key);
        return Array.from(new Set([...reqMissing, ...rendered.missingKeys]));
    }, [activeDefs, variables, rendered.missingKeys]);

    const handleSaveDraft = async () => {
        if (!subject.trim()) {
            toast.error('Escribe un asunto antes de guardar el borrador.');
            return;
        }
        setSavingDraft(true);
        try {
            const res = await axios.post<{ draft: CommunicationLogItem }>('/admin/comunicaciones/borradores', {
                draft_id: draftId,
                template_id: templateId === 'none' || templateId.startsWith('sys:') ? null : Number(templateId),
                template_name: templateName,
                student_user_id: selectedStudent?.id ?? null,
                recipient_name: recipientName || 'Borrador sin destinatario',
                recipient_email: recipientEmail || null,
                subject,
                body_html: bodyHtml,
                variables,
            });
            setDraftId(res.data.draft.id);
            onHistoryUpdated();
            toast.success('Borrador guardado en el historial.');
        } catch {
            toast.error('No se pudo guardar el borrador.');
        } finally {
            setSavingDraft(false);
        }
    };

    const handleCopySubject = async () => {
        await navigator.clipboard.writeText(rendered.subject);
        toast.success('Asunto copiado al portapapeles.');
    };

    const handleCopyFormatted = async () => {
        try {
            if (typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
                const htmlBlob = new Blob([rendered.fullHtml], { type: 'text/html' });
                const textBlob = new Blob([rendered.innerHtml.replace(/<[^>]+>/g, ' ')], { type: 'text/plain' });
                await navigator.clipboard.write([
                    new ClipboardItem({ 'text/html': htmlBlob, 'text/plain': textBlob }),
                ]);
            } else {
                await navigator.clipboard.writeText(rendered.fullHtml);
            }
            toast.success('Correo con formato copiado.');
        } catch {
            toast.error('No se pudo copiar el correo con formato.');
        }
    };

    const handleDownloadHtml = () => {
        const blob = new Blob([rendered.fullHtml], { type: 'text/html;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `correo-sapius-${Date.now()}.html`;
        a.click();
        URL.revokeObjectURL(url);
    };

    const handleSendConfirmed = async () => {
        setSending(true);
        try {
            const res = await axios.post<{ message: string }>('/admin/comunicaciones/enviar', {
                draft_id: draftId,
                template_id: templateId === 'none' || templateId.startsWith('sys:') ? null : Number(templateId),
                template_name: templateName,
                student_user_id: selectedStudent?.id ?? null,
                recipient_name: recipientName,
                recipient_email: recipientEmail,
                subject,
                body_html: bodyHtml,
                variables,
                variable_definitions: activeDefs,
            });
            setConfirmSendOpen(false);
            setDraftId(null);
            onHistoryUpdated();
            toast.success(res.data.message);
        } catch (err: unknown) {
            const msg =
                axios.isAxiosError(err) && err.response?.data?.message
                    ? String(err.response.data.message)
                    : 'Error al enviar el correo.';
            toast.error(msg);
        } finally {
            setSending(false);
        }
    };

    const activeTemplates = templates.filter((t) => t.is_active);
    const unsyncedSystemTemplates = systemTemplates.filter(
        (st) => !activeTemplates.some((t) => t.source_filename === st.source_tag),
    );

    return (
        <div className="space-y-4">
            <Alert variant={mailStatus.configured ? 'default' : 'destructive'}>
                {mailStatus.configured ? <CheckCircle2 className="h-4 w-4" /> : <AlertTriangle className="h-4 w-4" />}
                <AlertTitle>{mailStatus.configured ? 'Servicio de correo configurado' : 'Envío directo no configurado'}</AlertTitle>
                <AlertDescription>{mailStatus.message}</AlertDescription>
            </Alert>

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-12">
                <div className="space-y-4 xl:col-span-6">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">1. Alumno y plantilla</CardTitle>
                            <CardDescription>
                                Busca un alumno para autocompletar sus datos y selecciona una plantilla activa.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {/* Buscador de alumnos */}
                            <div className="relative">
                                <Label className="text-xs">Buscar alumno (nombre, correo, usuario o folio)</Label>
                                <div className="relative mt-1">
                                    <Search className="absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        value={studentQuery}
                                        onChange={(e) => setStudentQuery(e.target.value)}
                                        placeholder="Escribe al menos 2 letras..."
                                        className="pl-9"
                                    />
                                </div>
                                {(searchingStudents || studentResults.length > 0) && (
                                    <div className="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border bg-popover p-1 shadow-md">
                                        {searchingStudents && (
                                            <div className="px-3 py-2 text-xs text-muted-foreground">Buscando...</div>
                                        )}
                                        {studentResults.map((st) => (
                                            <button
                                                key={st.id}
                                                type="button"
                                                onClick={() => handleSelectStudent(st)}
                                                className="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-xs hover:bg-accent"
                                            >
                                                <div>
                                                    <div className="font-semibold">{st.name}</div>
                                                    <div className="text-muted-foreground">{st.email}</div>
                                                </div>
                                                {st.course_name && (
                                                    <Badge variant="secondary" className="text-[10px]">
                                                        {st.course_name}
                                                    </Badge>
                                                )}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {selectedStudent && (
                                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/30 px-3 py-2 text-xs">
                                    <div className="flex items-center gap-2">
                                        <UserCheck className="h-4 w-4 text-emerald-600" />
                                        <span>
                                            <strong>{selectedStudent.name}</strong> ({selectedStudent.email})
                                        </span>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        className="h-7 text-xs"
                                        onClick={() => onViewStudentHistory(selectedStudent.id, selectedStudent.name)}
                                    >
                                        <History className="mr-1 h-3.5 w-3.5" />
                                        Historial del alumno
                                    </Button>
                                </div>
                            )}

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <Label className="text-xs">Nombre del destinatario</Label>
                                    <Input
                                        className="mt-1"
                                        value={recipientName}
                                        onChange={(e) => setRecipientName(e.target.value)}
                                        placeholder="Nombre completo"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Correo del destinatario</Label>
                                    <Input
                                        className="mt-1"
                                        type="email"
                                        value={recipientEmail}
                                        onChange={(e) => setRecipientEmail(e.target.value)}
                                        placeholder="correo@ejemplo.com"
                                    />
                                </div>
                            </div>

                            <div>
                                <Label className="text-xs">Plantilla predefinida</Label>
                                <Select value={templateId} onValueChange={handleSelectTemplate}>
                                    <SelectTrigger className="mt-1">
                                        <SelectValue placeholder="Selecciona una plantilla o redacta libremente" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Redacción libre (sin plantilla)</SelectItem>
                                        {activeTemplates.map((t) => (
                                            <SelectItem key={t.id} value={String(t.id)}>
                                                {t.category_name ? `[${t.category_name}] ` : ''}
                                                {t.name}
                                            </SelectItem>
                                        ))}
                                        {unsyncedSystemTemplates.map((st) => (
                                            <SelectItem key={`sys:${st.system_key}`} value={`sys:${st.system_key}`}>
                                                ⚡ [Sistema · {st.category}] {st.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {activeDefs.length > 0 && (
                                <div className="space-y-2 rounded-lg border p-3">
                                    <div className="text-xs font-semibold">Variables de la plantilla</div>
                                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        {activeDefs.map((def) => {
                                            const val = variables[def.key] ?? '';
                                            const isMissing = def.required && !val.trim();
                                            return (
                                                <div key={def.key}>
                                                    <Label className="text-[11px]">
                                                        {def.label}
                                                        {def.required && <span className="ml-1 text-destructive">*</span>}
                                                    </Label>
                                                    <Input
                                                        className={`mt-1 h-8 text-xs ${isMissing ? 'border-amber-500' : ''}`}
                                                        value={val}
                                                        onChange={(e) =>
                                                            setVariables((prev) => ({ ...prev, [def.key]: e.target.value }))
                                                        }
                                                        placeholder={`{{${def.key}}}`}
                                                    />
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            <div>
                                <Label className="text-xs">Asunto</Label>
                                <Input
                                    className="mt-1"
                                    value={subject}
                                    onChange={(e) => setSubject(e.target.value)}
                                    placeholder="Asunto del correo..."
                                />
                            </div>

                            <div className="flex items-center justify-between">
                                <Label className="text-xs">Contenido</Label>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="h-7 text-xs"
                                    onClick={() => setContentMode(contentMode === 'visual' ? 'html' : 'visual')}
                                >
                                    <Code className="mr-1 h-3.5 w-3.5" />
                                    {contentMode === 'visual' ? 'Ver HTML' : 'Editor visual'}
                                </Button>
                            </div>

                            {contentMode === 'visual' ? (
                                <RichTextEditor
                                    variant="standard"
                                    content={bodyHtml}
                                    onChange={setBodyHtml}
                                    imageUploadUrl="/admin/comunicaciones/imagenes"
                                />
                            ) : (
                                <Textarea
                                    rows={10}
                                    className="font-mono text-xs"
                                    value={bodyHtml}
                                    onChange={(e) => setBodyHtml(e.target.value)}
                                />
                            )}

                            {/* Acciones */}
                            <div className="flex flex-wrap items-center gap-2 pt-2">
                                <Button type="button" variant="outline" size="sm" onClick={handleSaveDraft} disabled={savingDraft}>
                                    <Save className="mr-1.5 h-4 w-4" />
                                    {savingDraft ? 'Guardando...' : 'Guardar borrador'}
                                </Button>
                                <Button type="button" variant="outline" size="sm" onClick={handleCopySubject}>
                                    <Copy className="mr-1.5 h-4 w-4" />
                                    Copiar asunto
                                </Button>
                                <Button type="button" variant="outline" size="sm" onClick={handleCopyFormatted}>
                                    <Copy className="mr-1.5 h-4 w-4" />
                                    Copiar con formato
                                </Button>
                                <Button type="button" variant="outline" size="sm" onClick={handleDownloadHtml}>
                                    <Download className="mr-1.5 h-4 w-4" />
                                    Descargar HTML
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={!mailStatus.configured || !recipientEmail.trim() || !subject.trim()}
                                    onClick={() => setConfirmSendOpen(true)}
                                >
                                    <Send className="mr-1.5 h-4 w-4" />
                                    Enviar correo
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Vista previa en tiempo real */}
                <div className="xl:col-span-6">
                    <Card className="sticky top-4">
                        <CardHeader className="pb-3">
                            <div className="flex items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="text-base">Vista previa en tiempo real</CardTitle>
                                    <CardDescription className="truncate">
                                        Asunto: {rendered.subject || '(Sin asunto)'}
                                    </CardDescription>
                                </div>
                                <div className="flex rounded-lg border p-0.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={previewMode === 'desktop' ? 'default' : 'ghost'}
                                        onClick={() => setPreviewMode('desktop')}
                                    >
                                        <Monitor className="mr-1 h-3.5 w-3.5" />
                                        Escritorio
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={previewMode === 'mobile' ? 'default' : 'ghost'}
                                        onClick={() => setPreviewMode('mobile')}
                                    >
                                        <Smartphone className="mr-1 h-3.5 w-3.5" />
                                        Móvil
                                    </Button>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="flex justify-center bg-slate-100 p-4 dark:bg-slate-900/50">
                            <iframe
                                title="Vista previa correo personalizado"
                                srcDoc={rendered.fullHtml}
                                className={`h-[680px] rounded-xl border bg-white shadow-sm transition-all ${
                                    previewMode === 'mobile' ? 'w-[375px]' : 'w-full'
                                }`}
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Confirmación de envío */}
            <Dialog open={confirmSendOpen} onOpenChange={setConfirmSendOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Confirmar envío de correo</DialogTitle>
                        <DialogDescription>
                            Revisa los datos antes de enviar el comunicado institucional.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2 text-sm">
                        <p>
                            <strong>Destinatario:</strong> {recipientName} ({recipientEmail})
                        </p>
                        <p>
                            <strong>Asunto:</strong> {rendered.subject}
                        </p>
                        {missingRequired.length > 0 && (
                            <Alert variant="destructive">
                                <AlertTriangle className="h-4 w-4" />
                                <AlertTitle>Variables pendientes</AlertTitle>
                                <AlertDescription>
                                    Completa estas variables antes de enviar: {missingRequired.join(', ')}
                                </AlertDescription>
                            </Alert>
                        )}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmSendOpen(false)}>
                            Cancelar
                        </Button>
                        <Button
                            onClick={handleSendConfirmed}
                            disabled={sending || missingRequired.length > 0}
                        >
                            {sending ? 'Enviando...' : 'Confirmar y enviar'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
