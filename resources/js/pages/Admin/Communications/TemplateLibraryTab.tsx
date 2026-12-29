import axios from 'axios';
import {
    Code,
    Copy,
    Edit,
    Eye,
    FileUp,
    FolderPlus,
    MoreHorizontal,
    Plus,
    RefreshCw,
    Search,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import RichTextEditor from '@/components/editor/RichTextEditor';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import type {
    CommunicationCategory,
    CommunicationTemplate,
    CommunicationVisualSetting,
    DocxCandidate,
    SystemEmailTemplateCandidate,
    TemplateVariableDef,
} from './types';
import { extractTemplateVariables, renderClientEmailHtml } from './types';

interface Props {
    categories: CommunicationCategory[];
    templates: CommunicationTemplate[];
    systemTemplates?: SystemEmailTemplateCandidate[];
    builtInVariables: TemplateVariableDef[];
    visualSettings: CommunicationVisualSetting;
    onCategoriesChange: (categories: CommunicationCategory[]) => void;
    onTemplatesChange: (templates: CommunicationTemplate[]) => void;
    onUseTemplate: (template: CommunicationTemplate) => void;
}

export function TemplateLibraryTab({
    categories,
    templates,
    systemTemplates = [],
    builtInVariables,
    visualSettings,
    onCategoriesChange,
    onTemplatesChange,
    onUseTemplate,
}: Props) {
    const [search, setSearch] = useState('');
    const [selectedCategoryId, setSelectedCategoryId] = useState<string>('all');
    const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'inactive'>('all');

    // Template modal state
    const [tplModalOpen, setTplModalOpen] = useState(false);
    const [editingTpl, setEditingTpl] = useState<CommunicationTemplate | null>(null);
    const [tplName, setTplName] = useState('');
    const [tplCategoryId, setTplCategoryId] = useState<string>('none');
    const [tplSubject, setTplSubject] = useState('');
    const [tplBody, setTplBody] = useState('');
    const [tplNotes, setTplNotes] = useState('');
    const [tplActive, setTplActive] = useState(true);
    const [tplVars, setTplVars] = useState<TemplateVariableDef[]>([]);
    const [editorMode, setEditorMode] = useState<'visual' | 'html' | 'preview'>('visual');
    const [customVarName, setCustomVarName] = useState('');
    const [savingTpl, setSavingTpl] = useState(false);

    // Categories modal state
    const [catModalOpen, setCatModalOpen] = useState(false);
    const [catName, setCatName] = useState('');
    const [catColor, setCatColor] = useState('#101E33');
    const [editingCat, setEditingCat] = useState<CommunicationCategory | null>(null);

    // DOCX import state
    const docxInputRef = useRef<HTMLInputElement>(null);
    const [importingDocx, setImportingDocx] = useState(false);
    const [docxModalOpen, setDocxModalOpen] = useState(false);
    const [docxFilename, setDocxFilename] = useState('');
    const [docxCandidates, setDocxCandidates] = useState<DocxCandidate[]>([]);
    const [confirmingDocx, setConfirmingDocx] = useState(false);

    // System templates sync state
    const [systemModalOpen, setSystemModalOpen] = useState(false);
    const [selectedSystemKeys, setSelectedSystemKeys] = useState<string[]>(() =>
        systemTemplates.map((s) => s.system_key),
    );
    const [importingSystem, setImportingSystem] = useState(false);

    const filteredTemplates = useMemo(() => {
        const q = search.trim().toLowerCase();
        return templates.filter((t) => {
            if (selectedCategoryId !== 'all') {
                if (selectedCategoryId === 'none' && t.category_id !== null) return false;
                if (selectedCategoryId !== 'none' && String(t.category_id) !== selectedCategoryId) return false;
            }
            if (statusFilter === 'active' && !t.is_active) return false;
            if (statusFilter === 'inactive' && t.is_active) return false;
            if (!q) return true;
            return (
                t.name.toLowerCase().includes(q) ||
                t.subject.toLowerCase().includes(q) ||
                (t.category_name ?? '').toLowerCase().includes(q)
            );
        });
    }, [templates, search, selectedCategoryId, statusFilter]);

    const openNewTemplate = () => {
        setEditingTpl(null);
        setTplName('');
        setTplCategoryId('none');
        setTplSubject('');
        setTplBody('<p></p>');
        setTplNotes('');
        setTplActive(true);
        setTplVars([]);
        setEditorMode('visual');
        setTplModalOpen(true);
    };

    const openEditTemplate = (t: CommunicationTemplate) => {
        setEditingTpl(t);
        setTplName(t.name);
        setTplCategoryId(t.category_id ? String(t.category_id) : 'none');
        setTplSubject(t.subject);
        setTplBody(t.body_html);
        setTplNotes(t.notes ?? '');
        setTplActive(t.is_active);
        setTplVars(t.variables ?? []);
        setEditorMode('visual');
        setTplModalOpen(true);
    };

    const syncVarsFromContent = (nextSubject: string, nextBody: string) => {
        setTplVars((prev) => extractTemplateVariables(nextSubject, nextBody, prev, builtInVariables));
    };

    const insertVariable = (key: string) => {
        const token = `{{${key}}}`;
        const nextBody = `${tplBody}${tplBody.endsWith('</p>') ? '' : '<p>'}${token}`;
        setTplBody(nextBody);
        syncVarsFromContent(tplSubject, nextBody);
    };

    const handleAddCustomVar = () => {
        const key = customVarName
            .trim()
            .toLowerCase()
            .replace(/[^a-z0-9_]+/g, '_')
            .replace(/^_+|_+$/g, '');
        if (!key) return;
        insertVariable(key);
        setCustomVarName('');
    };

    const handleSaveTemplate = async () => {
        if (!tplName.trim() || !tplSubject.trim()) {
            toast.error('Nombre y asunto son obligatorios.');
            return;
        }
        setSavingTpl(true);
        const payload = {
            name: tplName.trim(),
            category_id: tplCategoryId === 'none' ? null : Number(tplCategoryId),
            subject: tplSubject.trim(),
            body_html: tplBody,
            notes: tplNotes.trim() || null,
            is_active: tplActive,
            variables: extractTemplateVariables(tplSubject, tplBody, tplVars, builtInVariables),
        };
        try {
            if (editingTpl) {
                const res = await axios.put<{ templates: CommunicationTemplate[]; categories: CommunicationCategory[] }>(
                    `/admin/comunicaciones/plantillas/${editingTpl.id}`,
                    payload,
                );
                onTemplatesChange(res.data.templates);
                onCategoriesChange(res.data.categories);
                toast.success('Plantilla actualizada.');
            } else {
                const res = await axios.post<{ templates: CommunicationTemplate[]; categories: CommunicationCategory[] }>(
                    '/admin/comunicaciones/plantillas',
                    payload,
                );
                onTemplatesChange(res.data.templates);
                onCategoriesChange(res.data.categories);
                toast.success('Plantilla creada.');
            }
            setTplModalOpen(false);
        } catch {
            toast.error('No se pudo guardar la plantilla.');
        } finally {
            setSavingTpl(false);
        }
    };

    const handleDuplicate = async (t: CommunicationTemplate) => {
        try {
            const res = await axios.post<{ templates: CommunicationTemplate[]; categories: CommunicationCategory[] }>(
                `/admin/comunicaciones/plantillas/${t.id}/duplicar`,
            );
            onTemplatesChange(res.data.templates);
            onCategoriesChange(res.data.categories);
            toast.success('Plantilla duplicada (inactiva por defecto).');
        } catch {
            toast.error('No se pudo duplicar la plantilla.');
        }
    };

    const handleToggle = async (t: CommunicationTemplate) => {
        try {
            const res = await axios.patch<{ templates: CommunicationTemplate[] }>(
                `/admin/comunicaciones/plantillas/${t.id}/toggle`,
            );
            onTemplatesChange(res.data.templates);
        } catch {
            toast.error('No se pudo cambiar el estado.');
        }
    };

    const handleDeleteTemplate = async (t: CommunicationTemplate) => {
        if (!window.confirm(`¿Eliminar la plantilla "${t.name}"?`)) return;
        try {
            const res = await axios.delete<{ templates: CommunicationTemplate[]; categories: CommunicationCategory[] }>(
                `/admin/comunicaciones/plantillas/${t.id}`,
            );
            onTemplatesChange(res.data.templates);
            onCategoriesChange(res.data.categories);
            toast.success('Plantilla eliminada.');
        } catch {
            toast.error('No se pudo eliminar la plantilla.');
        }
    };

    const handleSaveCategory = async () => {
        if (!catName.trim()) return;
        try {
            if (editingCat) {
                const res = await axios.put<{ categories: CommunicationCategory[]; templates: CommunicationTemplate[] }>(
                    `/admin/comunicaciones/categorias/${editingCat.id}`,
                    { name: catName.trim(), color: catColor },
                );
                onCategoriesChange(res.data.categories);
                onTemplatesChange(res.data.templates);
                toast.success('Categoría actualizada.');
            } else {
                const res = await axios.post<{ categories: CommunicationCategory[] }>(
                    '/admin/comunicaciones/categorias',
                    { name: catName.trim(), color: catColor },
                );
                onCategoriesChange(res.data.categories);
                toast.success('Categoría creada.');
            }
            setCatName('');
            setEditingCat(null);
        } catch {
            toast.error('No se pudo guardar la categoría.');
        }
    };

    const handleDeleteCategory = async (c: CommunicationCategory) => {
        if (!window.confirm(`¿Eliminar la categoría "${c.name}"?`)) return;
        try {
            const res = await axios.delete<{ categories: CommunicationCategory[]; templates: CommunicationTemplate[] }>(
                `/admin/comunicaciones/categorias/${c.id}`,
            );
            onCategoriesChange(res.data.categories);
            onTemplatesChange(res.data.templates);
            toast.success('Categoría eliminada.');
        } catch {
            toast.error('No se pudo eliminar la categoría.');
        }
    };

    const handleDocxFileSelected = async (file: File) => {
        setImportingDocx(true);
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await axios.post<{ filename: string; candidates: DocxCandidate[] }>(
                '/admin/comunicaciones/plantillas/importar-docx',
                fd,
                { headers: { 'Content-Type': 'multipart/form-data' } },
            );
            setDocxFilename(res.data.filename);
            setDocxCandidates(
                res.data.candidates.map((c) => ({
                    ...c,
                    selected: true,
                    category_id:
                        categories.find(
                            (cat) =>
                                c.suggested_category &&
                                cat.name.toLowerCase() === c.suggested_category.toLowerCase(),
                        )?.id ?? null,
                })),
            );
            setDocxModalOpen(true);
        } catch {
            toast.error('No se pudo procesar el archivo Word (.docx).');
        } finally {
            setImportingDocx(false);
        }
    };

    const handleConfirmDocxImport = async () => {
        const selected = docxCandidates.filter((c) => c.selected);
        if (selected.length === 0) {
            toast.error('Selecciona al menos una plantilla para guardar.');
            return;
        }
        setConfirmingDocx(true);
        try {
            const res = await axios.post<{
                created_count: number;
                templates: CommunicationTemplate[];
                categories: CommunicationCategory[];
            }>('/admin/comunicaciones/plantillas/importar-docx/confirmar', {
                filename: docxFilename,
                items: selected.map((c) => ({
                    name: c.name,
                    subject: c.subject,
                    body_html: c.body_html,
                    category_id: c.category_id ?? null,
                    is_active: true,
                    variables: c.variables,
                })),
            });
            onTemplatesChange(res.data.templates);
            onCategoriesChange(res.data.categories);
            setDocxModalOpen(false);
            toast.success(`${res.data.created_count} plantilla(s) importada(s) correctamente.`);
        } catch {
            toast.error('Error al guardar las plantillas importadas.');
        } finally {
            setConfirmingDocx(false);
        }
    };

    const handleImportSystemTemplates = async () => {
        if (selectedSystemKeys.length === 0) {
            toast.error('Selecciona al menos una plantilla del sistema.');
            return;
        }
        setImportingSystem(true);
        try {
            const res = await axios.post<{
                imported_count: number;
                templates: CommunicationTemplate[];
                categories: CommunicationCategory[];
            }>('/admin/comunicaciones/plantillas/importar-sistema', {
                keys: selectedSystemKeys,
            });
            onTemplatesChange(res.data.templates);
            onCategoriesChange(res.data.categories);
            setSystemModalOpen(false);
            toast.success(`${res.data.imported_count} plantilla(s) del sistema sincronizadas en tu biblioteca.`);
        } catch {
            toast.error('No se pudieron importar las plantillas del sistema.');
        } finally {
            setImportingSystem(false);
        }
    };

    const previewHtml = useMemo(() => {
        if (editorMode !== 'preview') return '';
        return renderClientEmailHtml(tplSubject, tplBody, {}, visualSettings).fullHtml;
    }, [editorMode, tplSubject, tplBody, visualSettings]);

    return (
        <div className="space-y-4">
            <input
                ref={docxInputRef}
                type="file"
                accept=".docx"
                className="hidden"
                onChange={(e) => {
                    const f = e.target.files?.[0];
                    e.target.value = '';
                    if (f) handleDocxFileSelected(f);
                }}
            />

            <Card>
                <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <CardTitle>Biblioteca de plantillas</CardTitle>
                            <CardDescription>
                                Crea, organiza o importa plantillas desde Word (.docx) con variables dinámicas.
                            </CardDescription>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {systemTemplates.length > 0 && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setSelectedSystemKeys(systemTemplates.map((s) => s.system_key));
                                        setSystemModalOpen(true);
                                    }}
                                >
                                    <RefreshCw className="mr-1.5 h-4 w-4 text-[#FF6B52]" />
                                    Sincronizar Correos del Sistema ({systemTemplates.length})
                                </Button>
                            )}
                            <Button variant="outline" size="sm" onClick={() => setCatModalOpen(true)}>
                                <FolderPlus className="mr-1.5 h-4 w-4" />
                                Categorías ({categories.length})
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={importingDocx}
                                onClick={() => docxInputRef.current?.click()}
                            >
                                <FileUp className="mr-1.5 h-4 w-4" />
                                {importingDocx ? 'Procesando .docx...' : 'Importar Word (.docx)'}
                            </Button>
                            <Button size="sm" onClick={openNewTemplate}>
                                <Plus className="mr-1.5 h-4 w-4" />
                                Nueva plantilla
                            </Button>
                        </div>
                    </div>
                </CardHeader>

                <CardContent className="space-y-4">
                    {/* Filtros */}
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por nombre, asunto o categoría..."
                                className="pl-9"
                            />
                        </div>
                        <Select value={selectedCategoryId} onValueChange={setSelectedCategoryId}>
                            <SelectTrigger className="w-[200px]">
                                <SelectValue placeholder="Categoría" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todas las categorías</SelectItem>
                                <SelectItem value="none">Sin categoría</SelectItem>
                                {categories.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.name} ({c.templates_count})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select
                            value={statusFilter}
                            onValueChange={(v) => setStatusFilter(v as 'all' | 'active' | 'inactive')}
                        >
                            <SelectTrigger className="w-[150px]">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="active">Activas</SelectItem>
                                <SelectItem value="inactive">Inactivas</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    {filteredTemplates.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-10 text-center">
                            <Sparkles className="mx-auto h-8 w-8 text-muted-foreground" />
                            <h3 className="mt-3 text-base font-semibold">
                                {templates.length === 0
                                    ? 'Aún no hay plantillas guardadas'
                                    : 'No se encontraron plantillas con esos filtros'}
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {templates.length === 0
                                    ? 'Crea una nueva plantilla o importa un documento Word (.docx) para comenzar.'
                                    : 'Intenta cambiar los filtros de búsqueda o categoría.'}
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Plantilla</TableHead>
                                        <TableHead>Categoría</TableHead>
                                        <TableHead>Variables</TableHead>
                                        <TableHead>Activa</TableHead>
                                        <TableHead className="text-right">Acciones</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {filteredTemplates.map((t) => (
                                        <TableRow key={t.id}>
                                            <TableCell>
                                                <div className="font-semibold">{t.name}</div>
                                                <div className="max-w-md truncate text-xs text-muted-foreground">
                                                    Asunto: {t.subject}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {t.category_name ? (
                                                    <Badge
                                                        variant="outline"
                                                        style={{ borderColor: t.category_color || undefined }}
                                                    >
                                                        {t.category_name}
                                                    </Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">Sin categoría</span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex max-w-[220px] flex-wrap gap-1">
                                                    {(t.variables ?? []).slice(0, 4).map((v) => (
                                                        <Badge key={v.key} variant="secondary" className="text-[10px]">
                                                            {`{{${v.key}}}`}
                                                        </Badge>
                                                    ))}
                                                    {(t.variables ?? []).length > 4 && (
                                                        <Badge variant="secondary" className="text-[10px]">
                                                            +{(t.variables ?? []).length - 4}
                                                        </Badge>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <Switch checked={t.is_active} onCheckedChange={() => handleToggle(t)} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="inline-flex items-center gap-1.5">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => onUseTemplate(t)}
                                                    >
                                                        Usar en generador
                                                    </Button>
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild>
                                                            <Button size="icon" variant="ghost">
                                                                <MoreHorizontal className="h-4 w-4" />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end">
                                                            <DropdownMenuItem onClick={() => openEditTemplate(t)}>
                                                                <Edit className="mr-2 h-4 w-4" />
                                                                Editar
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem onClick={() => handleDuplicate(t)}>
                                                                <Copy className="mr-2 h-4 w-4" />
                                                                Duplicar
                                                            </DropdownMenuItem>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                className="text-destructive"
                                                                onClick={() => handleDeleteTemplate(t)}
                                                            >
                                                                <Trash2 className="mr-2 h-4 w-4" />
                                                                Eliminar
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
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

            {/* Modal Crear/Editar Plantilla */}
            <Dialog open={tplModalOpen} onOpenChange={setTplModalOpen}>
                <DialogContent className="max-h-[92vh] max-w-4xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{editingTpl ? 'Editar plantilla' : 'Nueva plantilla'}</DialogTitle>
                        <DialogDescription>
                            Configura el nombre, categoría, asunto, contenido enriquecido o HTML y variables dinámicas.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <Label className="text-xs">Nombre de la plantilla</Label>
                                <Input
                                    className="mt-1"
                                    value={tplName}
                                    onChange={(e) => setTplName(e.target.value)}
                                    placeholder="Ej. Confirmación de inscripción"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Categoría</Label>
                                <Select value={tplCategoryId} onValueChange={setTplCategoryId}>
                                    <SelectTrigger className="mt-1">
                                        <SelectValue placeholder="Sin categoría" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Sin categoría</SelectItem>
                                        {categories.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                {c.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div>
                            <Label className="text-xs">Asunto del correo (soporta variables como {'{{nombre}}'})</Label>
                            <Input
                                className="mt-1"
                                value={tplSubject}
                                onChange={(e) => {
                                    setTplSubject(e.target.value);
                                    syncVarsFromContent(e.target.value, tplBody);
                                }}
                                placeholder="Ej. Hola {{primer_nombre}}, información sobre tu curso"
                            />
                        </div>

                        {/* Barra de inserción de variables */}
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <span className="text-xs font-semibold">Insertar variable dinámica</span>
                                <div className="flex items-center gap-1.5">
                                    <Input
                                        className="h-7 w-40 text-xs"
                                        value={customVarName}
                                        onChange={(e) => setCustomVarName(e.target.value)}
                                        placeholder="nueva_variable"
                                    />
                                    <Button type="button" size="sm" variant="secondary" className="h-7 text-xs" onClick={handleAddCustomVar}>
                                        + Agregar
                                    </Button>
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {builtInVariables.map((v) => (
                                    <Button
                                        key={v.key}
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="h-6 px-2 text-[11px]"
                                        onClick={() => insertVariable(v.key)}
                                    >
                                        {`{{${v.key}}}`}
                                    </Button>
                                ))}
                            </div>
                        </div>

                        {/* Selector de modo: Visual / HTML / Vista previa */}
                        <div className="flex items-center justify-between">
                            <Label className="text-xs">Contenido del correo</Label>
                            <div className="flex rounded-lg border p-0.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={editorMode === 'visual' ? 'default' : 'ghost'}
                                    onClick={() => setEditorMode('visual')}
                                >
                                    Editor visual
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={editorMode === 'html' ? 'default' : 'ghost'}
                                    onClick={() => setEditorMode('html')}
                                >
                                    <Code className="mr-1 h-3.5 w-3.5" />
                                    Editor HTML
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={editorMode === 'preview' ? 'default' : 'ghost'}
                                    onClick={() => setEditorMode('preview')}
                                >
                                    <Eye className="mr-1 h-3.5 w-3.5" />
                                    Vista previa
                                </Button>
                            </div>
                        </div>

                        {editorMode === 'visual' && (
                            <RichTextEditor
                                variant="full"
                                content={tplBody}
                                onChange={(val) => {
                                    setTplBody(val);
                                    syncVarsFromContent(tplSubject, val);
                                }}
                                imageUploadUrl="/admin/comunicaciones/imagenes"
                            />
                        )}
                        {editorMode === 'html' && (
                            <Textarea
                                rows={12}
                                className="font-mono text-xs"
                                value={tplBody}
                                onChange={(e) => {
                                    setTplBody(e.target.value);
                                    syncVarsFromContent(tplSubject, e.target.value);
                                }}
                            />
                        )}
                        {editorMode === 'preview' && (
                            <iframe
                                title="Vista previa plantilla"
                                srcDoc={previewHtml}
                                className="h-[400px] w-full rounded-lg border bg-white"
                            />
                        )}

                        {tplVars.length > 0 && (
                            <div className="rounded-lg border p-3">
                                <div className="mb-2 text-xs font-semibold">Variables detectadas ({tplVars.length})</div>
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {tplVars.map((v, idx) => (
                                        <div key={v.key} className="flex items-center justify-between gap-2 rounded border px-2.5 py-1.5 text-xs">
                                            <div>
                                                <span className="font-mono font-semibold">{`{{${v.key}}}`}</span>
                                                <span className="ml-2 text-muted-foreground">{v.label}</span>
                                            </div>
                                            <label className="flex items-center gap-1.5">
                                                <Checkbox
                                                    checked={v.required}
                                                    onCheckedChange={(checked) => {
                                                        const next = [...tplVars];
                                                        next[idx] = { ...v, required: Boolean(checked) };
                                                        setTplVars(next);
                                                    }}
                                                />
                                                Obligatoria
                                            </label>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="flex items-center justify-between">
                            <label className="flex items-center gap-2 text-sm">
                                <Switch checked={tplActive} onCheckedChange={setTplActive} />
                                Plantilla activa
                            </label>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setTplModalOpen(false)}>
                            Cancelar
                        </Button>
                        <Button onClick={handleSaveTemplate} disabled={savingTpl}>
                            {savingTpl ? 'Guardando...' : 'Guardar plantilla'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal Categorías */}
            <Dialog open={catModalOpen} onOpenChange={setCatModalOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Administrar categorías</DialogTitle>
                        <DialogDescription>Organiza tus plantillas por tipo de comunicado.</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="flex gap-2">
                            <Input
                                value={catName}
                                onChange={(e) => setCatName(e.target.value)}
                                placeholder="Nombre de categoría"
                            />
                            <input
                                type="color"
                                value={catColor}
                                onChange={(e) => setCatColor(e.target.value)}
                                className="h-9 w-10 cursor-pointer rounded border p-0.5"
                            />
                            <Button onClick={handleSaveCategory}>
                                {editingCat ? 'Actualizar' : 'Agregar'}
                            </Button>
                        </div>

                        <div className="max-h-64 space-y-2 overflow-y-auto">
                            {categories.length === 0 ? (
                                <p className="text-center text-xs text-muted-foreground py-4">
                                    Sin categorías registradas aún.
                                </p>
                            ) : (
                                categories.map((c) => (
                                    <div key={c.id} className="flex items-center justify-between rounded-lg border px-3 py-2">
                                        <div className="flex items-center gap-2">
                                            <span className="h-3 w-3 rounded-full" style={{ backgroundColor: c.color }} />
                                            <span className="text-sm font-medium">{c.name}</span>
                                            <Badge variant="secondary" className="text-[10px]">
                                                {c.templates_count}
                                            </Badge>
                                        </div>
                                        <div className="flex gap-1">
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                onClick={() => {
                                                    setEditingCat(c);
                                                    setCatName(c.name);
                                                    setCatColor(c.color);
                                                }}
                                            >
                                                <Edit className="h-3.5 w-3.5" />
                                            </Button>
                                            <Button size="icon" variant="ghost" onClick={() => handleDeleteCategory(c)}>
                                                <Trash2 className="h-3.5 w-3.5 text-destructive" />
                                            </Button>
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Modal Revisión Importación .docx */}
            <Dialog open={docxModalOpen} onOpenChange={setDocxModalOpen}>
                <DialogContent className="max-h-[90vh] max-w-4xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Revisar plantillas importadas ({docxFilename})</DialogTitle>
                        <DialogDescription>
                            Verifica el nombre, asunto, categoría, variables detectadas y contenido antes de guardar.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4">
                        {docxCandidates.map((cand, idx) => (
                            <Card key={idx}>
                                <CardContent className="space-y-3 pt-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <label className="flex items-center gap-2 text-sm font-semibold">
                                            <Checkbox
                                                checked={cand.selected ?? true}
                                                onCheckedChange={(checked) => {
                                                    const next = [...docxCandidates];
                                                    next[idx] = { ...cand, selected: Boolean(checked) };
                                                    setDocxCandidates(next);
                                                }}
                                            />
                                            Incluir plantilla #{idx + 1}
                                        </label>
                                        <div className="flex flex-wrap gap-1">
                                            {cand.variables.map((v) => (
                                                <Badge key={v.key} variant="secondary" className="text-[10px]">
                                                    {`{{${v.key}}}`}
                                                </Badge>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        <div>
                                            <Label className="text-xs">Nombre</Label>
                                            <Input
                                                className="mt-1"
                                                value={cand.name}
                                                onChange={(e) => {
                                                    const next = [...docxCandidates];
                                                    next[idx] = { ...cand, name: e.target.value };
                                                    setDocxCandidates(next);
                                                }}
                                            />
                                        </div>
                                        <div>
                                            <Label className="text-xs">Asunto</Label>
                                            <Input
                                                className="mt-1"
                                                value={cand.subject}
                                                onChange={(e) => {
                                                    const next = [...docxCandidates];
                                                    next[idx] = { ...cand, subject: e.target.value };
                                                    setDocxCandidates(next);
                                                }}
                                            />
                                        </div>
                                        <div>
                                            <Label className="text-xs">Categoría</Label>
                                            <Select
                                                value={cand.category_id ? String(cand.category_id) : 'none'}
                                                onValueChange={(val) => {
                                                    const next = [...docxCandidates];
                                                    next[idx] = {
                                                        ...cand,
                                                        category_id: val === 'none' ? null : Number(val),
                                                    };
                                                    setDocxCandidates(next);
                                                }}
                                            >
                                                <SelectTrigger className="mt-1">
                                                    <SelectValue placeholder="Sin categoría" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="none">Sin categoría</SelectItem>
                                                    {categories.map((c) => (
                                                        <SelectItem key={c.id} value={String(c.id)}>
                                                            {c.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>

                                    <RichTextEditor
                                        variant="standard"
                                        content={cand.body_html}
                                        onChange={(val) => {
                                            const next = [...docxCandidates];
                                            next[idx] = {
                                                ...cand,
                                                body_html: val,
                                                variables: extractTemplateVariables(
                                                    cand.subject,
                                                    val,
                                                    cand.variables,
                                                    builtInVariables,
                                                ),
                                            };
                                            setDocxCandidates(next);
                                        }}
                                    />
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDocxModalOpen(false)}>
                            Cancelar
                        </Button>
                        <Button onClick={handleConfirmDocxImport} disabled={confirmingDocx}>
                            {confirmingDocx ? 'Guardando...' : 'Guardar plantillas seleccionadas'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal Sincronizar Correos del Sistema */}
            <Dialog open={systemModalOpen} onOpenChange={setSystemModalOpen}>
                <DialogContent className="max-h-[85vh] max-w-2xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Sincronizar Correos Automáticos del Sistema</DialogTitle>
                        <DialogDescription>
                            Importa o actualiza las plantillas de <em>Correos y Plantillas</em> dentro de tu biblioteca de Correos Predefinidos para enviarlas manualmente a cualquier alumno.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2 py-2">
                        {systemTemplates.map((st) => {
                            const checked = selectedSystemKeys.includes(st.system_key);
                            const alreadyImported = templates.some((t) => t.source_filename === st.source_tag);
                            return (
                                <label
                                    key={st.system_key}
                                    className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 hover:bg-muted/40"
                                >
                                    <Checkbox
                                        checked={checked}
                                        onCheckedChange={(val) => {
                                            setSelectedSystemKeys((prev) =>
                                                val
                                                    ? Array.from(new Set([...prev, st.system_key]))
                                                    : prev.filter((k) => k !== st.system_key),
                                            );
                                        }}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm font-semibold">{st.name}</span>
                                            <Badge variant="outline" className="text-[10px]">
                                                {st.category}
                                            </Badge>
                                            {alreadyImported && (
                                                <Badge variant="secondary" className="text-[10px]">
                                                    Ya en biblioteca
                                                </Badge>
                                            )}
                                            {st.is_customized && (
                                                <Badge className="bg-[#FF6B52] text-[10px] text-white">
                                                    Texto personalizado
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-0.5 text-xs text-muted-foreground">{st.description}</p>
                                    </div>
                                </label>
                            );
                        })}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setSystemModalOpen(false)}>
                            Cancelar
                        </Button>
                        <Button onClick={handleImportSystemTemplates} disabled={importingSystem}>
                            {importingSystem ? 'Sincronizando...' : `Importar / Actualizar (${selectedSystemKeys.length})`}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
