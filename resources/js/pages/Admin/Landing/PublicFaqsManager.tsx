import { router } from '@inertiajs/react';
import { Edit, HelpCircle, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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

export interface AdminFaqItem {
    id: number;
    group_key: 'antes-de-comprar' | 'conoce-tu-preparacion' | 'despues-de-comprar';
    category_key: string;
    category_title: string;
    question: string;
    answer: string;
    is_featured: boolean;
    position: number;
    is_active: boolean;
}

const GROUP_LABELS: Record<string, string> = {
    'antes-de-comprar': 'Antes de comprar',
    'conoce-tu-preparacion': 'Conoce tu preparación',
    'despues-de-comprar': 'Después de comprar',
};

export function PublicFaqsManager({ faqs = [] }: { faqs: AdminFaqItem[] }) {
    const [selectedGroup, setSelectedGroup] = useState<string>('antes-de-comprar');
    const [search, setSearch] = useState('');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingFaq, setEditingFaq] = useState<AdminFaqItem | null>(null);
    const [isSubmitting, setIsSubmitting] = useState(false);

    const [form, setForm] = useState({
        group_key: 'antes-de-comprar',
        category_title: 'Productos y elección de curso',
        question: '',
        answer: '',
        is_featured: false,
        position: 1,
        is_active: true,
    });

    const filteredFaqs = faqs.filter((f) => {
        if (f.group_key !== selectedGroup) {
            return false;
        }
        if (!search.trim()) {
            return true;
        }
        const q = search.toLowerCase();

        return (
            f.question.toLowerCase().includes(q) ||
            f.answer.toLowerCase().includes(q) ||
            f.category_title.toLowerCase().includes(q)
        );
    });

    const openCreate = () => {
        setEditingFaq(null);
        setForm({
            group_key: selectedGroup,
            category_title: filteredFaqs[0]?.category_title || 'General',
            question: '',
            answer: '',
            is_featured: false,
            position: filteredFaqs.length + 1,
            is_active: true,
        });
        setIsModalOpen(true);
    };

    const openEdit = (faq: AdminFaqItem) => {
        setEditingFaq(faq);
        setForm({
            group_key: faq.group_key,
            category_title: faq.category_title,
            question: faq.question,
            answer: faq.answer,
            is_featured: faq.is_featured,
            position: faq.position || 1,
            is_active: faq.is_active,
        });
        setIsModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);

        if (editingFaq) {
            router.put(`/admin/configuraciones/faqs/${editingFaq.id}`, form, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Pregunta actualizada.');
                    setIsModalOpen(false);
                },
                onFinish: () => setIsSubmitting(false),
            });
        } else {
            router.post('/admin/configuraciones/faqs', form, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Pregunta agregada.');
                    setIsModalOpen(false);
                },
                onFinish: () => setIsSubmitting(false),
            });
        }
    };

    const handleDelete = (faq: AdminFaqItem) => {
        if (!confirm(`¿Eliminar la pregunta "${faq.question}"?`)) {
            return;
        }
        router.delete(`/admin/configuraciones/faqs/${faq.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Pregunta eliminada.'),
        });
    };

    const handleReset = () => {
        if (!confirm('¿Restaurar el banco oficial de preguntas frecuentes?')) {
            return;
        }
        router.post('/admin/configuraciones/faqs/reset', {}, {
            preserveScroll: true,
            onSuccess: () => toast.success('Banco de FAQs restaurado.'),
        });
    };

    return (
        <div className="space-y-5">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 className="text-base sm:text-lg font-semibold text-[#101E33] dark:text-neutral-100">
                        Preguntas Frecuentes (FAQs)
                    </h3>
                    <p className="text-xs sm:text-sm text-neutral-500">
                        Administra las preguntas mostradas en el Inicio y en la página de Preguntas Frecuentes.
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
                        <Plus className="w-4 h-4" /> Nueva Pregunta
                    </Button>
                </div>
            </div>

            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="flex flex-wrap gap-1.5 bg-neutral-100 dark:bg-neutral-800 p-1.5 rounded-xl">
                    {Object.entries(GROUP_LABELS).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setSelectedGroup(key)}
                            className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                                selectedGroup === key
                                    ? 'bg-[#101E33] text-white shadow-xs'
                                    : 'text-neutral-600 dark:text-neutral-300 hover:bg-white/60'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <Input
                    placeholder="Buscar pregunta o categoría..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    className="sm:max-w-xs h-9"
                />
            </div>

            <div className="space-y-3">
                {filteredFaqs.length === 0 ? (
                    <Card className="border-dashed text-center py-10">
                        <CardContent>
                            <HelpCircle className="w-10 h-10 text-neutral-300 mx-auto mb-2" />
                            <p className="text-sm text-neutral-500">No hay preguntas en este grupo.</p>
                        </CardContent>
                    </Card>
                ) : (
                    filteredFaqs.map((faq) => (
                        <Card key={faq.id} className={!faq.is_active ? 'opacity-60' : ''}>
                            <CardHeader className="py-3 px-4 flex flex-row items-start justify-between gap-4 space-y-0">
                                <div className="space-y-1">
                                    <div className="flex items-center gap-2 flex-wrap">
                                        <Badge variant="outline" className="text-[10px]">{faq.category_title}</Badge>
                                        <span className="text-[11px] text-neutral-400">#{faq.position}</span>
                                        {!faq.is_active && <Badge variant="secondary" className="text-[10px]">Inactiva</Badge>}
                                    </div>
                                    <CardTitle className="text-sm font-bold text-[#101E33] dark:text-neutral-100">
                                        {faq.question}
                                    </CardTitle>
                                    <p className="text-xs text-neutral-600 dark:text-neutral-400 line-clamp-2">{faq.answer}</p>
                                </div>
                                <div className="flex items-center gap-1 shrink-0">
                                    <Button type="button" variant="ghost" size="sm" onClick={() => openEdit(faq)}>
                                        <Edit className="w-3.5 h-3.5 mr-1" /> Editar
                                    </Button>
                                    <Button type="button" variant="ghost" size="sm" className="text-red-600 hover:text-red-700" onClick={() => handleDelete(faq)}>
                                        <Trash2 className="w-3.5 h-3.5" />
                                    </Button>
                                </div>
                            </CardHeader>
                        </Card>
                    ))
                )}
            </div>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-2xl lg:max-w-3xl max-h-[90vh] overflow-y-auto p-6 sm:p-8">
                    <DialogHeader>
                        <DialogTitle>{editingFaq ? 'Editar Pregunta Frecuente' : 'Nueva Pregunta Frecuente'}</DialogTitle>
                        <DialogDescription>Se mostrará en la sección de dudas de la landing pública.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <Label className="text-xs">Bloque</Label>
                                <Select
                                    value={form.group_key}
                                    onValueChange={(value) => setForm({ ...form, group_key: value })}
                                >
                                    <SelectTrigger className="mt-1 w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(GROUP_LABELS).map(([k, lbl]) => (
                                            <SelectItem key={k} value={k}>
                                                {lbl}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Categoría</Label>
                                <Input required value={form.category_title} onChange={(e) => setForm({ ...form, category_title: e.target.value })} className="mt-1" />
                            </div>
                        </div>

                        <div>
                            <Label className="text-xs">Pregunta</Label>
                            <Input required value={form.question} onChange={(e) => setForm({ ...form, question: e.target.value })} className="mt-1" />
                        </div>

                        <div>
                            <Label className="text-xs">Respuesta</Label>
                            <Textarea required rows={4} value={form.answer} onChange={(e) => setForm({ ...form, answer: e.target.value })} className="mt-1" />
                        </div>

                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2.5">
                                <Switch
                                    id="faq_active"
                                    checked={form.is_active}
                                    onCheckedChange={(checked) => setForm({ ...form, is_active: checked })}
                                />
                                <Label htmlFor="faq_active" className="text-xs cursor-pointer">Activa públicamente</Label>
                            </div>
                            <div className="flex items-center gap-2">
                                <Label className="text-xs">Orden:</Label>
                                <Input type="number" min={1} className="w-20 h-8" value={form.position} onChange={(e) => setForm({ ...form, position: Number(e.target.value) })} />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsModalOpen(false)}>Cancelar</Button>
                            <Button type="submit" disabled={isSubmitting} className="bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold">
                                {isSubmitting ? 'Guardando...' : 'Guardar Pregunta'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
