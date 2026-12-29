import { Link } from '@inertiajs/react';
import axios from 'axios';
import { ExternalLink, Monitor, RotateCcw, Save, Smartphone, Sparkles, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import RichTextEditor from '@/components/editor/RichTextEditor';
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
import { Switch } from '@/components/ui/switch';
import type { CommunicationVisualSetting } from './types';
import { renderClientEmailHtml } from './types';

interface Props {
    visualSettings: CommunicationVisualSetting;
    onUpdated: (settings: CommunicationVisualSetting) => void;
}

const FONT_OPTIONS = [
    {
        label: 'Plus Jakarta Sans (Oficial Sapius)',
        value: "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif",
    },
    {
        label: 'Arial / Helvetica (Clásica)',
        value: 'Arial, Helvetica, sans-serif',
    },
    {
        label: 'Georgia / Serif (Editorial)',
        value: "Georgia, 'Times New Roman', serif",
    },
];

export function VisualIdentityTab({ visualSettings, onUpdated }: Props) {
    const [form, setForm] = useState<CommunicationVisualSetting>(visualSettings);
    const [saving, setSaving] = useState(false);
    const [previewMode, setPreviewMode] = useState<'desktop' | 'mobile'>('desktop');
    const logoInputRef = useRef<HTMLInputElement>(null);
    const bannerInputRef = useRef<HTMLInputElement>(null);

    const handleUploadImage = async (file: File, field: 'logo_url' | 'banner_image_url') => {
        const fd = new FormData();
        fd.append('image', file);
        try {
            const res = await axios.post<{ url: string }>('/admin/comunicaciones/imagenes', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setForm((prev) => ({ ...prev, [field]: res.data.url }));
            toast.success('Imagen subida correctamente.');
        } catch {
            toast.error('No se pudo subir la imagen.');
        }
    };

    const handleSave = async () => {
        setSaving(true);
        try {
            const res = await axios.put<{ visualSettings: CommunicationVisualSetting }>(
                '/admin/comunicaciones/identidad-visual',
                form,
            );
            onUpdated(res.data.visualSettings);
            setForm(res.data.visualSettings);
            toast.success('Identidad visual guardada.');
        } catch {
            toast.error('Error al guardar la identidad visual.');
        } finally {
            setSaving(false);
        }
    };

    const handleResetDefaults = () => {
        setForm({
            ...form,
            logo_url: '/img/brand2026/logo-sapius-light.png',
            primary_color: '#101E33',
            accent_color: '#FF6B52',
            background_color: '#F4F6FA',
            surface_color: '#FFFFFF',
            text_color: '#1E293B',
            font_family: FONT_OPTIONS[0].value,
            header_title: 'SAPIUS',
            header_subtitle: 'Tu formación, nuestra pasión',
            show_accent_bar: true,
            show_header_badge: false,
            header_badge_text: 'Comunicado Institucional',
            banner_image_url: null,
        });
    };

    const samplePreview = renderClientEmailHtml(
        'Ejemplo de comunicado institucional Sapius',
        '<p>Hola <strong>{{nombre}}</strong>,</p><p>Este es un ejemplo de cómo se visualizarán tus correos institucionales con la plantilla maestra de Sapius en dispositivos móviles y clientes de correo.</p><ul><li>Diseño adaptable de 600px</li><li>Tipografía y colores oficiales</li></ul>',
        { nombre: 'Alumno de Ejemplo', correo: 'alumno@ejemplo.com' },
        form,
    );

    return (
        <div className="grid grid-cols-1 gap-6 xl:grid-cols-12">
            <div className="space-y-4 xl:col-span-6">
                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <CardTitle>Plantilla Visual Maestra</CardTitle>
                                <CardDescription>
                                    Configura los colores, logotipo, encabezado, firma y pie reutilizables en todos los correos.
                                </CardDescription>
                            </div>
                            <Button variant="outline" size="sm" onClick={handleResetDefaults}>
                                <RotateCcw className="mr-1.5 h-3.5 w-3.5" />
                                Valores Sapius
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#FF6B52]/30 bg-[#FFF6F3] px-3 py-2.5 text-xs text-[#101E33]">
                            <div className="flex items-center gap-2">
                                <Sparkles className="h-4 w-4 shrink-0 text-[#FF6B52]" />
                                <span>
                                    <strong>Identidad compartida:</strong> estos colores, logotipo y encabezado se aplican también a los 11 correos automáticos de <em>Correos y Plantillas</em>.
                                </span>
                            </div>
                            <Link
                                href="/admin/correos"
                                className="inline-flex items-center gap-1 font-semibold text-[#FF6B52] hover:underline"
                            >
                                Ver correos del sistema
                                <ExternalLink className="h-3 w-3" />
                            </Link>
                        </div>
                        <input
                            ref={logoInputRef}
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            className="hidden"
                            onChange={(e) => {
                                const f = e.target.files?.[0];
                                e.target.value = '';
                                if (f) handleUploadImage(f, 'logo_url');
                            }}
                        />
                        <input
                            ref={bannerInputRef}
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            className="hidden"
                            onChange={(e) => {
                                const f = e.target.files?.[0];
                                e.target.value = '';
                                if (f) handleUploadImage(f, 'banner_image_url');
                            }}
                        />

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <Label className="text-xs">Logotipo (URL o subir)</Label>
                                <div className="mt-1 flex gap-2">
                                    <Input
                                        value={form.logo_url ?? ''}
                                        onChange={(e) => setForm({ ...form, logo_url: e.target.value })}
                                        placeholder="/img/brand2026/logo-sapius-light.png"
                                    />
                                    <Button type="button" variant="outline" size="icon" onClick={() => logoInputRef.current?.click()} title="Subir logotipo">
                                        <Upload className="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                            <div>
                                <Label className="text-xs">Banner gráfico opcional</Label>
                                <div className="mt-1 flex gap-2">
                                    <Input
                                        value={form.banner_image_url ?? ''}
                                        onChange={(e) => setForm({ ...form, banner_image_url: e.target.value || null })}
                                        placeholder="URL de imagen o subir"
                                    />
                                    <Button type="button" variant="outline" size="icon" onClick={() => bannerInputRef.current?.click()} title="Subir banner">
                                        <Upload className="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                            {(
                                [
                                    ['primary_color', 'Primario'],
                                    ['accent_color', 'Acento'],
                                    ['background_color', 'Fondo'],
                                    ['surface_color', 'Tarjeta'],
                                    ['text_color', 'Texto'],
                                ] as const
                            ).map(([field, label]) => (
                                <div key={field}>
                                    <Label className="text-xs">{label}</Label>
                                    <div className="mt-1 flex items-center gap-1.5">
                                        <input
                                            type="color"
                                            value={form[field]}
                                            onChange={(e) => setForm({ ...form, [field]: e.target.value })}
                                            className="h-8 w-8 cursor-pointer rounded border border-input bg-transparent p-0.5"
                                        />
                                        <Input
                                            value={form[field]}
                                            onChange={(e) => setForm({ ...form, [field]: e.target.value })}
                                            className="h-8 px-1.5 font-mono text-xs"
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <Label className="text-xs">Tipografía</Label>
                                <Select
                                    value={form.font_family}
                                    onValueChange={(val) => setForm({ ...form, font_family: val })}
                                >
                                    <SelectTrigger className="mt-1">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {FONT_OPTIONS.map((opt) => (
                                            <SelectItem key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Título del encabezado (fallback)</Label>
                                <Input
                                    className="mt-1"
                                    value={form.header_title ?? ''}
                                    onChange={(e) => setForm({ ...form, header_title: e.target.value })}
                                />
                            </div>
                        </div>

                        <div>
                            <Label className="text-xs">Subtítulo / Lema del encabezado</Label>
                            <Input
                                className="mt-1"
                                value={form.header_subtitle ?? ''}
                                onChange={(e) => setForm({ ...form, header_subtitle: e.target.value })}
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-6 rounded-lg border p-3">
                            <label className="flex items-center gap-2 text-sm">
                                <Switch
                                    checked={form.show_accent_bar}
                                    onCheckedChange={(checked) => setForm({ ...form, show_accent_bar: checked })}
                                />
                                Barra superior acento
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <Switch
                                    checked={form.show_header_badge}
                                    onCheckedChange={(checked) => setForm({ ...form, show_header_badge: checked })}
                                />
                                Etiqueta en encabezado
                            </label>
                            {form.show_header_badge && (
                                <Input
                                    className="h-8 w-52 text-xs"
                                    value={form.header_badge_text ?? ''}
                                    onChange={(e) => setForm({ ...form, header_badge_text: e.target.value })}
                                    placeholder="Texto de etiqueta"
                                />
                            )}
                        </div>

                        <div>
                            <Label className="mb-1.5 block text-xs">Firma institucional</Label>
                            <RichTextEditor
                                variant="compact"
                                content={form.signature_html ?? ''}
                                onChange={(val) => setForm({ ...form, signature_html: val })}
                            />
                        </div>

                        <div>
                            <Label className="mb-1.5 block text-xs">Pie de correo (soporta {'{{correo}}'})</Label>
                            <RichTextEditor
                                variant="compact"
                                content={form.footer_html ?? ''}
                                onChange={(val) => setForm({ ...form, footer_html: val })}
                            />
                        </div>

                        <div className="flex justify-end">
                            <Button onClick={handleSave} disabled={saving}>
                                <Save className="mr-1.5 h-4 w-4" />
                                {saving ? 'Guardando...' : 'Guardar identidad visual'}
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="xl:col-span-6">
                <Card className="sticky top-4">
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between gap-2">
                            <div>
                                <CardTitle className="text-base">Vista previa responsiva</CardTitle>
                                <CardDescription>Compatible con clientes de correo y móviles</CardDescription>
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
                            title="Vista previa identidad visual"
                            srcDoc={samplePreview.fullHtml}
                            className={`h-[640px] rounded-xl border bg-white shadow-sm transition-all ${
                                previewMode === 'mobile' ? 'w-[375px]' : 'w-full'
                            }`}
                        />
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
