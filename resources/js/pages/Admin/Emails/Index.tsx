import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import {
    Eye,
    Mail,
    Monitor,
    Palette,
    RefreshCw,
    RotateCcw,
    Save,
    Send,
    Smartphone,
    Users,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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

interface FieldMeta {
    label: string;
    type: 'text' | 'textarea';
}

interface TemplateItem {
    key: string;
    category: string;
    name: string;
    description: string;
    placeholders: string[];
    fields: Record<string, FieldMeta>;
    defaults: Record<string, string>;
    values: Record<string, string>;
    is_customized: boolean;
}

interface CohortOption {
    id: number;
    label: string;
    category: string;
}

interface Props {
    templates: TemplateItem[];
    cohorts: CohortOption[];
    selectedKey: string;
    selectedCohortId: number | null;
    initialPreview: {
        subject: string;
        html: string;
    };
    canEdit: boolean;
    routePrefix: string;
}

export default function EmailTemplatesIndex({
    templates,
    cohorts,
    selectedKey: initialKey,
    selectedCohortId: initialCohortId,
    initialPreview,
    canEdit,
    routePrefix,
}: Props) {
    const [selectedKey, setSelectedKey] = useState(initialKey);
    const [selectedCohortId, setSelectedCohortId] = useState<string>(
        initialCohortId ? String(initialCohortId) : '',
    );

    const activeTemplate =
        templates.find((t) => t.key === selectedKey) || templates[0];

    const [draftFields, setDraftFields] = useState<Record<string, string>>(
        () => ({ ...(activeTemplate?.values ?? {}) }),
    );
    const [preview, setPreview] = useState(initialPreview);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [viewportMode, setViewportMode] = useState<'desktop' | 'mobile'>('desktop');
    const [saving, setSaving] = useState(false);
    const [sendingTest, setSendingTest] = useState(false);

    const refreshPreview = useCallback(
        async (
            key: string,
            cohortIdStr: string,
            fieldsOverride?: Record<string, string>,
        ) => {
            setPreviewLoading(true);
            try {
                const response = await axios.post(`${routePrefix}/correos/preview`, {
                    key,
                    cohort_id: cohortIdStr ? Number(cohortIdStr) : null,
                    fields: canEdit ? fieldsOverride : undefined,
                });
                setPreview(response.data);
            } catch {
                toast.error('No se pudo actualizar la vista previa del correo.');
            } finally {
                setPreviewLoading(false);
            }
        },
        [canEdit, routePrefix],
    );

    const handleSelectTemplate = (nextKey: string) => {
        const found = templates.find((t) => t.key === nextKey);
        setSelectedKey(nextKey);
        const nextValues = { ...(found?.values ?? {}) };
        setDraftFields(nextValues);
        void refreshPreview(nextKey, selectedCohortId, nextValues);
    };

    const handleSelectCohort = (nextCohortId: string) => {
        const normalized = nextCohortId === '__default__' ? '' : nextCohortId;
        setSelectedCohortId(normalized);
        void refreshPreview(selectedKey, normalized, draftFields);
    };

    useEffect(() => {
        if (!canEdit) return;
        const timer = window.setTimeout(() => {
            void refreshPreview(selectedKey, selectedCohortId, draftFields);
        }, 450);
        return () => window.clearTimeout(timer);
    }, [draftFields, canEdit, refreshPreview, selectedKey, selectedCohortId]);

    const handleSave = () => {
        if (!canEdit) return;
        setSaving(true);
        router.put(
            `/admin/correos/${selectedKey}`,
            { fields: draftFields },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Plantilla guardada correctamente'),
                onError: () => toast.error('No se pudo guardar la plantilla'),
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleReset = () => {
        if (!canEdit) return;
        if (!confirm('¿Restaurar los textos originales de esta plantilla?')) return;
        setSaving(true);
        router.post(
            `/admin/correos/${selectedKey}/reset`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    const nextValues = { ...(activeTemplate?.defaults ?? {}) };
                    setDraftFields(nextValues);
                    void refreshPreview(selectedKey, selectedCohortId, nextValues);
                    toast.success('Plantilla restaurada a los valores por defecto');
                },
                onError: () => toast.error('No se pudo restaurar la plantilla'),
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleSendTest = () => {
        setSendingTest(true);
        router.post(
            `${routePrefix}/correos/${selectedKey}/send-test`,
            {
                cohort_id: selectedCohortId ? Number(selectedCohortId) : null,
                fields: canEdit ? draftFields : undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Correo de prueba enviado a tu dirección'),
                onError: () => toast.error('No se pudo enviar el correo de prueba'),
                onFinish: () => setSendingTest(false),
            },
        );
    };

    return (
        <>
            <Head title="Correos y Vista Previa" />

            <div className="w-full space-y-5 p-4 sm:p-6">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#101E33] dark:text-neutral-100 flex items-center gap-2">
                            <Mail className="w-6 h-6 text-[#FF6B52]" />
                            {canEdit ? 'Correos Automáticos y Vista Previa' : 'Vista Previa de Correos para Alumnos'}
                        </h1>
                        <p className="text-xs sm:text-sm text-neutral-500 mt-0.5">
                            {canEdit
                                ? 'Edita los textos de los correos que envía la plataforma y previsualiza en tiempo real cómo los ven tus alumnos.'
                                : 'Consulta exactamente cómo reciben tus alumnos cada correo automático según el curso o cohorte seleccionado.'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={handleSendTest}
                            disabled={sendingTest}
                            className="h-9 gap-1.5"
                        >
                            <Send className="w-4 h-4" />
                            {sendingTest ? 'Enviando...' : 'Enviarme correo de prueba'}
                        </Button>
                        {canEdit && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => router.visit('/admin/comunicaciones/correos-predefinidos?tab=visual')}
                                    className="h-9 gap-1.5"
                                >
                                    <Palette className="w-4 h-4 text-[#FF6B52]" />
                                    Identidad Visual Sapius
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.visit(
                                            `/admin/comunicaciones/correos-predefinidos?system_key=${encodeURIComponent(selectedKey)}`,
                                        )
                                    }
                                    className="h-9 gap-1.5"
                                >
                                    <Users className="w-4 h-4 text-[#101E33]" />
                                    Enviar a alumno en Predefinidos
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleReset}
                                    disabled={saving}
                                    className="h-9 gap-1.5"
                                >
                                    <RotateCcw className="w-4 h-4" />
                                    Restaurar defecto
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={handleSave}
                                    disabled={saving}
                                    className="h-9 gap-1.5 bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold"
                                >
                                    <Save className="w-4 h-4" />
                                    {saving ? 'Guardando...' : 'Guardar cambios'}
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {/* Selectores superiores */}
                <Card className="border-neutral-200/80 dark:border-neutral-800">
                    <CardContent className="p-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-semibold">Plantilla de correo</Label>
                            <Select value={selectedKey} onValueChange={handleSelectTemplate}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Selecciona una plantilla" />
                                </SelectTrigger>
                                <SelectContent>
                                    {templates.map((tpl) => (
                                        <SelectItem key={tpl.key} value={tpl.key}>
                                            <span className="font-medium">{tpl.name}</span>
                                            <span className="text-xs text-muted-foreground ml-2">
                                                ({tpl.category})
                                            </span>
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label className="text-xs font-semibold">Simular con el curso / cohorte</Label>
                            <Select
                                value={selectedCohortId || '__default__'}
                                onValueChange={handleSelectCohort}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Datos de ejemplo" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__default__">Datos de ejemplo (Genérico)</SelectItem>
                                    {cohorts.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </CardContent>
                </Card>

                <div className="grid grid-cols-1 xl:grid-cols-12 gap-5">
                    {/* Editor / Detalles */}
                    <Card className="xl:col-span-5 border-neutral-200/80 dark:border-neutral-800 h-fit">
                        <CardHeader className="pb-3 border-b border-neutral-100 dark:border-neutral-800">
                            <div className="flex items-center justify-between gap-2">
                                <CardTitle className="text-base">{activeTemplate?.name}</CardTitle>
                                {activeTemplate?.is_customized && (
                                    <Badge variant="secondary" className="text-[11px]">
                                        Personalizado
                                    </Badge>
                                )}
                            </div>
                            <CardDescription className="text-xs">
                                {activeTemplate?.description}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-4 space-y-4">
                            {!canEdit && (
                                <div className="rounded-lg border border-blue-200 bg-blue-50/70 p-3 text-xs text-blue-900">
                                    Modo lectura para docentes: puedes cambiar el curso arriba para verificar cómo reciben el correo tus alumnos o enviarte una prueba.
                                </div>
                            )}

                            {canEdit && activeTemplate && activeTemplate.placeholders.length > 0 && (
                                <div className="space-y-1">
                                    <p className="text-[11px] font-medium text-neutral-500">
                                        Variables disponibles (puedes usarlas en el texto):
                                    </p>
                                    <div className="flex flex-wrap gap-1.5">
                                        {activeTemplate.placeholders.map((ph) => (
                                            <Badge
                                                key={ph}
                                                variant="outline"
                                                className="font-mono text-[11px]"
                                            >
                                                {ph}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {activeTemplate &&
                                Object.entries(activeTemplate.fields).map(([fieldKey, meta]) => (
                                    <div key={fieldKey} className="space-y-1.5">
                                        <Label htmlFor={`field_${fieldKey}`} className="text-xs font-semibold">
                                            {meta.label}
                                        </Label>
                                        {meta.type === 'textarea' ? (
                                            <Textarea
                                                id={`field_${fieldKey}`}
                                                rows={fieldKey === 'rules_text' ? 5 : 3}
                                                disabled={!canEdit}
                                                value={draftFields[fieldKey] ?? ''}
                                                onChange={(e) =>
                                                    setDraftFields((prev) => ({
                                                        ...prev,
                                                        [fieldKey]: e.target.value,
                                                    }))
                                                }
                                                className="text-xs"
                                            />
                                        ) : (
                                            <Input
                                                id={`field_${fieldKey}`}
                                                disabled={!canEdit}
                                                value={draftFields[fieldKey] ?? ''}
                                                onChange={(e) =>
                                                    setDraftFields((prev) => ({
                                                        ...prev,
                                                        [fieldKey]: e.target.value,
                                                    }))
                                                }
                                                className="text-xs"
                                            />
                                        )}
                                    </div>
                                ))}
                        </CardContent>
                    </Card>

                    {/* Vista Previa en Vivo */}
                    <Card className="xl:col-span-7 border-neutral-200/80 dark:border-neutral-800 overflow-hidden">
                        <CardHeader className="py-3 px-4 border-b border-neutral-100 bg-neutral-50/70 dark:border-neutral-800 dark:bg-neutral-900/50 flex flex-row items-center justify-between gap-2">
                            <div className="min-w-0">
                                <div className="flex items-center gap-2 text-xs text-neutral-500">
                                    <Eye className="w-3.5 h-3.5 shrink-0" />
                                    <span>Asunto:</span>
                                    <strong className="text-neutral-900 dark:text-neutral-100 truncate">
                                        {preview.subject}
                                    </strong>
                                </div>
                            </div>
                            <div className="flex items-center gap-1 shrink-0">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={viewportMode === 'desktop' ? 'default' : 'ghost'}
                                    className="h-7 px-2 text-xs"
                                    onClick={() => setViewportMode('desktop')}
                                >
                                    <Monitor className="w-3.5 h-3.5 mr-1" />
                                    Escritorio
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={viewportMode === 'mobile' ? 'default' : 'ghost'}
                                    className="h-7 px-2 text-xs"
                                    onClick={() => setViewportMode('mobile')}
                                >
                                    <Smartphone className="w-3.5 h-3.5 mr-1" />
                                    Celular
                                </Button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="h-7 w-7"
                                    disabled={previewLoading}
                                    onClick={() =>
                                        void refreshPreview(selectedKey, selectedCohortId, draftFields)
                                    }
                                    title="Actualizar vista previa"
                                >
                                    <RefreshCw className={`w-3.5 h-3.5 ${previewLoading ? 'animate-spin' : ''}`} />
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent className="p-4 bg-neutral-100 dark:bg-neutral-950 flex justify-center">
                            <div
                                className={`bg-white rounded-lg shadow-sm border border-neutral-200 overflow-hidden transition-all duration-200 ${
                                    viewportMode === 'mobile' ? 'w-[390px]' : 'w-full'
                                }`}
                            >
                                <iframe
                                    title="Vista previa del correo"
                                    srcDoc={preview.html}
                                    className="w-full h-[680px] border-0 bg-white"
                                    sandbox="allow-same-origin"
                                />
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

EmailTemplatesIndex.layout = {
    breadcrumbs: [{ title: 'Correos y Vista Previa', href: '#' }],
};
