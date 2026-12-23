import { router } from '@inertiajs/react';
import { Edit, Plus, RotateCcw, Tag, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import type { ScheduledCourseCandidate } from '@/components/public/PricingCard';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';

export interface AdminPricingPackage {
    id: number;
    pageScope: string;
    sectionGroup: string;
    title: string;
    ribbon: string | null;
    price: string;
    oldPrice: string | null;
    paymentNote: string;
    description: string | null;
    features: string[];
    footnote: string | null;
    ctaLabel: string;
    ctaMode: 'buy' | 'presale' | 'waitlist' | 'whatsapp';
    borderVariant: 'coral' | 'navy';
    scheduledCourseId: number | null;
    keywords: string[];
    whatsappLabel: string | null;
    customHref: string | null;
    position: number;
    isActive: boolean;
}

const SCOPE_OPTIONS = [
    { value: 'egel-nutricion', label: 'Curso EGEL Nutrición' },
    { value: 'egel-medicina', label: 'Curso EGEL Medicina' },
    { value: 'guias-nutricion', label: 'Guías Nutrición' },
    { value: 'guias-medicina', label: 'Guías Medicina' },
    { value: 'simuladores-nutricion', label: 'Simuladores Nutrición' },
    { value: 'simuladores-medicina', label: 'Simuladores Medicina' },
    { value: 'faq-compact', label: 'Tarjetas Compactas FAQ' },
];

interface Props {
    packages: AdminPricingPackage[];
    scheduledCourses: ScheduledCourseCandidate[];
}

export function PublicPackagesManager({ packages = [], scheduledCourses = [] }: Props) {
    const [selectedScope, setSelectedScope] = useState<string>('egel-nutricion');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingPkg, setEditingPkg] = useState<AdminPricingPackage | null>(null);
    const [isSubmitting, setIsSubmitting] = useState(false);

    const [form, setForm] = useState({
        page_scope: 'egel-nutricion',
        section_group: 'top',
        title: '',
        ribbon: '',
        price: '',
        old_price: '',
        payment_note: 'Un solo pago',
        description: '',
        features_text: '',
        footnote: '',
        cta_label: 'Comprar',
        cta_mode: 'buy',
        border_variant: 'coral',
        scheduled_course_id: '',
        keywords_text: '',
        whatsapp_label: '',
        custom_href: '',
        position: 1,
        is_active: true,
    });

    const filteredPackages = packages.filter((p) => p.pageScope === selectedScope);

    const openCreate = () => {
        setEditingPkg(null);
        setForm({
            page_scope: selectedScope,
            section_group: selectedScope === 'egel-nutricion' ? 'top' : 'main',
            title: '',
            ribbon: '',
            price: '',
            old_price: '',
            payment_note: 'Un solo pago',
            description: '',
            features_text: '',
            footnote: '',
            cta_label: 'Comprar',
            cta_mode: 'buy',
            border_variant: 'coral',
            scheduled_course_id: '',
            keywords_text: '',
            whatsapp_label: '',
            custom_href: '',
            position: filteredPackages.length + 1,
            is_active: true,
        });
        setIsModalOpen(true);
    };

    const openEdit = (pkg: AdminPricingPackage) => {
        setEditingPkg(pkg);
        setForm({
            page_scope: pkg.pageScope,
            section_group: pkg.sectionGroup || 'main',
            title: pkg.title,
            ribbon: pkg.ribbon || '',
            price: pkg.price,
            old_price: pkg.oldPrice || '',
            payment_note: pkg.paymentNote,
            description: pkg.description || '',
            features_text: (pkg.features || []).join('\n'),
            footnote: pkg.footnote || '',
            cta_label: pkg.ctaLabel,
            cta_mode: pkg.ctaMode,
            border_variant: pkg.borderVariant || 'coral',
            scheduled_course_id: pkg.scheduledCourseId ? String(pkg.scheduledCourseId) : '',
            keywords_text: (pkg.keywords || []).join(', '),
            whatsapp_label: pkg.whatsappLabel || '',
            custom_href: pkg.customHref || '',
            position: pkg.position || 1,
            is_active: pkg.isActive,
        });
        setIsModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);

        const payload = {
            page_scope: form.page_scope,
            section_group: form.section_group,
            title: form.title,
            ribbon: form.ribbon.trim() || null,
            price: form.price,
            old_price: form.old_price.trim() || null,
            payment_note: form.payment_note,
            description: form.description.trim() || null,
            features: form.features_text
                .split('\n')
                .map((s) => s.trim())
                .filter(Boolean),
            footnote: form.footnote.trim() || null,
            cta_label: form.cta_label,
            cta_mode: form.cta_mode,
            border_variant: form.border_variant,
            scheduled_course_id: form.scheduled_course_id ? Number(form.scheduled_course_id) : null,
            keywords: form.keywords_text
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean),
            whatsapp_label: form.whatsapp_label.trim() || null,
            custom_href: form.custom_href.trim() || null,
            position: Number(form.position) || 1,
            is_active: form.is_active,
        };

        if (editingPkg) {
            router.put(`/admin/configuraciones/packages/${editingPkg.id}`, payload, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Paquete actualizado.');
                    setIsModalOpen(false);
                },
                onFinish: () => setIsSubmitting(false),
            });
        } else {
            router.post('/admin/configuraciones/packages', payload, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Paquete creado.');
                    setIsModalOpen(false);
                },
                onFinish: () => setIsSubmitting(false),
            });
        }
    };

    const handleDelete = (pkg: AdminPricingPackage) => {
        if (!confirm(`¿Eliminar el paquete "${pkg.title}"?`)) {
            return;
        }
        router.delete(`/admin/configuraciones/packages/${pkg.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Paquete eliminado.'),
        });
    };

    const handleReset = () => {
        if (!confirm('¿Restaurar todos los paquetes comerciales a los valores oficiales? Se perderán cambios personalizados.')) {
            return;
        }
        router.post('/admin/configuraciones/packages/reset', {}, {
            preserveScroll: true,
            onSuccess: () => toast.success('Paquetes restaurados.'),
        });
    };

    return (
        <div className="space-y-5">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 className="text-base sm:text-lg font-semibold text-[#101E33] dark:text-neutral-100">
                        Catálogo Comercial y Tarjetas de Precios
                    </h3>
                    <p className="text-xs sm:text-sm text-neutral-500">
                        Edita precios, cintas 3D, beneficios y vinculación directa a cohortes o WhatsApp en cada página pública.
                    </p>
                </div>
                <div className="flex items-center gap-2 self-start sm:self-auto">
                    <Button type="button" variant="outline" size="sm" onClick={handleReset} className="h-9 rounded-lg gap-1.5">
                        <RotateCcw className="w-3.5 h-3.5" /> Restaurar Oficiales
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        onClick={openCreate}
                        className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold gap-1.5"
                    >
                        <Plus className="w-4 h-4" /> Nuevo Paquete
                    </Button>
                </div>
            </div>

            <div className="flex flex-wrap gap-1.5 bg-neutral-100 dark:bg-neutral-800 p-1.5 rounded-xl">
                {SCOPE_OPTIONS.map((opt) => (
                    <button
                        key={opt.value}
                        type="button"
                        onClick={() => setSelectedScope(opt.value)}
                        className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                            selectedScope === opt.value
                                ? 'bg-[#101E33] text-white shadow-xs'
                                : 'text-neutral-600 dark:text-neutral-300 hover:bg-white/60'
                        }`}
                    >
                        {opt.label}
                    </button>
                ))}
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                {filteredPackages.map((pkg) => (
                    <Card key={pkg.id} className={`flex flex-col justify-between border ${pkg.borderVariant === 'navy' ? 'border-[#101E33]/50' : 'border-[#FF6B52]/50'} ${!pkg.isActive ? 'opacity-60' : ''}`}>
                        <CardHeader className="pb-3">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <CardTitle className="text-base font-bold text-[#101E33] dark:text-neutral-100">
                                        {pkg.title}
                                    </CardTitle>
                                    <CardDescription className="text-xs mt-0.5">
                                        {pkg.price} {pkg.oldPrice && <span className="line-through text-neutral-400 ml-1">{pkg.oldPrice}</span>} • {pkg.paymentNote}
                                    </CardDescription>
                                </div>
                                <div className="flex flex-col items-end gap-1">
                                    {pkg.ribbon && (
                                        <Badge className="bg-[#FF6B52] text-white text-[10px]">{pkg.ribbon}</Badge>
                                    )}
                                    <Badge variant="outline" className="text-[10px]">
                                        {pkg.ctaLabel} ({pkg.ctaMode})
                                    </Badge>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="pt-0 space-y-3">
                            {pkg.description && (
                                <p className="text-xs text-neutral-600 dark:text-neutral-400 line-clamp-2">{pkg.description}</p>
                            )}
                            {pkg.features && pkg.features.length > 0 && (
                                <p className="text-[11px] text-neutral-500">{pkg.features.length} beneficios incluidos</p>
                            )}
                            <div className="flex items-center justify-between pt-2 border-t text-xs text-neutral-400">
                                <span className="flex items-center gap-1">
                                    <Tag className="w-3 h-3" /> Pos #{pkg.position} {pkg.scheduledCourseId ? `• Cohorte #${pkg.scheduledCourseId}` : ''}
                                </span>
                                <div className="flex items-center gap-1">
                                    <Button type="button" variant="ghost" size="sm" onClick={() => openEdit(pkg)}>
                                        <Edit className="w-3.5 h-3.5 mr-1" /> Editar
                                    </Button>
                                    <Button type="button" variant="ghost" size="sm" className="text-red-600 hover:text-red-700" onClick={() => handleDelete(pkg)}>
                                        <Trash2 className="w-3.5 h-3.5" />
                                    </Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-3xl lg:max-w-4xl max-h-[90vh] overflow-y-auto p-6 sm:p-8">
                    <DialogHeader>
                        <DialogTitle>{editingPkg ? `Editar: ${editingPkg.title}` : 'Nuevo Paquete Comercial'}</DialogTitle>
                        <DialogDescription>Configura los textos, precio, cinta 3D y acción del botón.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <Label className="text-xs">Página</Label>
                                <Select
                                    value={form.page_scope}
                                    onValueChange={(value) => setForm({ ...form, page_scope: value })}
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue placeholder="Selecciona página" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {SCOPE_OPTIONS.map((opt) => (
                                            <SelectItem key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Bloque</Label>
                                <Select
                                    value={form.section_group}
                                    onValueChange={(value) => setForm({ ...form, section_group: value })}
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue placeholder="Selecciona bloque" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="main">Principal</SelectItem>
                                        <SelectItem value="top">Superior (Nutrición)</SelectItem>
                                        <SelectItem value="bottom">Inferior (Cursos Completos)</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Posición</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={form.position}
                                    onChange={(e) => setForm({ ...form, position: Number(e.target.value) })}
                                    className="mt-1"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label className="text-xs">Título del Paquete</Label>
                                <Input required value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} className="mt-1" />
                            </div>
                            <div>
                                <Label className="text-xs">Cinta 3D (opcional)</Label>
                                <Input placeholder="Ej. MÁS POPULAR, PROMOCIÓN 2027" value={form.ribbon} onChange={(e) => setForm({ ...form, ribbon: e.target.value })} className="mt-1" />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <Label className="text-xs">Precio</Label>
                                <Input required placeholder="$5,999 MXN" value={form.price} onChange={(e) => setForm({ ...form, price: e.target.value })} className="mt-1" />
                            </div>
                            <div>
                                <Label className="text-xs">Precio Anterior (tachado)</Label>
                                <Input placeholder="$6,750 MXN" value={form.old_price} onChange={(e) => setForm({ ...form, old_price: e.target.value })} className="mt-1" />
                            </div>
                            <div>
                                <Label className="text-xs">Nota de Pago</Label>
                                <Input required value={form.payment_note} onChange={(e) => setForm({ ...form, payment_note: e.target.value })} className="mt-1" />
                            </div>
                        </div>

                        <div>
                            <Label className="text-xs">Descripción corta</Label>
                            <Textarea rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className="mt-1" />
                        </div>

                        <div>
                            <Label className="text-xs">Lista de Beneficios (uno por línea, opcional)</Label>
                            <Textarea rows={4} placeholder="10 semanas&#10;Videoclases&#10;Guía digital" value={form.features_text} onChange={(e) => setForm({ ...form, features_text: e.target.value })} className="mt-1" />
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <Label className="text-xs">Texto del Botón</Label>
                                <Select
                                    value={form.cta_label}
                                    onValueChange={(value) => setForm({ ...form, cta_label: value })}
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Comprar en preventa">Comprar en preventa</SelectItem>
                                        <SelectItem value="Aparta tu lugar">Aparta tu lugar</SelectItem>
                                        <SelectItem value="Comprar">Comprar</SelectItem>
                                        <SelectItem value="Preventa">Preventa</SelectItem>
                                        <SelectItem value="Lista de espera">Lista de espera</SelectItem>
                                        <SelectItem value="Consulta fechas">Consulta fechas</SelectItem>
                                        <SelectItem value="Forma tu grupo">Forma tu grupo</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Modo de Acción</Label>
                                <Select
                                    value={form.cta_mode}
                                    onValueChange={(value) => setForm({ ...form, cta_mode: value })}
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="buy">Compra directa (Checkout)</SelectItem>
                                        <SelectItem value="presale">Preventa (WhatsApp)</SelectItem>
                                        <SelectItem value="waitlist">Lista de espera (WhatsApp)</SelectItem>
                                        <SelectItem value="whatsapp">WhatsApp directo</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Borde de Tarjeta</Label>
                                <Select
                                    value={form.border_variant}
                                    onValueChange={(value) => setForm({ ...form, border_variant: value })}
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="coral">Coral (#FF6B52)</SelectItem>
                                        <SelectItem value="navy">Azul Marino (#101E33)</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <Label className="text-xs">Cohorte Programada (Solo vigentes y activas)</Label>
                                <Select
                                    value={form.scheduled_course_id || '__auto__'}
                                    onValueChange={(value) =>
                                        setForm({
                                            ...form,
                                            scheduled_course_id: value === '__auto__' ? '' : value,
                                        })
                                    }
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue placeholder="-- Detectar por palabras clave --" />
                                    </SelectTrigger>
                                    <SelectContent className="max-h-72">
                                        <SelectItem value="__auto__">-- Detectar por palabras clave --</SelectItem>
                                        {scheduledCourses.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                #{c.id} {c.course_title} ({c.identificador})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Palabras clave (separadas por coma)</Label>
                                <Input placeholder="nutricion, premium" value={form.keywords_text} onChange={(e) => setForm({ ...form, keywords_text: e.target.value })} className="mt-1" />
                            </div>
                        </div>

                        <div className="flex items-center gap-2.5 pt-1">
                            <Switch
                                id="pkg_active"
                                checked={form.is_active}
                                onCheckedChange={(checked) => setForm({ ...form, is_active: checked })}
                            />
                            <Label htmlFor="pkg_active" className="text-xs cursor-pointer">Paquete visible públicamente</Label>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsModalOpen(false)}>Cancelar</Button>
                            <Button type="submit" disabled={isSubmitting} className="bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold">
                                {isSubmitting ? 'Guardando...' : 'Guardar Paquete'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
