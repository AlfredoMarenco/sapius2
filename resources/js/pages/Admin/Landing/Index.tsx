import { Head, router } from '@inertiajs/react';
import { Image as ImageIcon, Award, GraduationCap, Plus, Trash2, Edit, BellRing, Sparkles, Tag, HelpCircle, Settings, CheckCircle2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import type { MiniTestConfig } from '@/components/public/MiniTestModal';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { LandingAdminNav } from './LandingAdminNav';
import { MiniTestConfigManager } from './MiniTest';
import { PublicFaqsManager } from './PublicFaqsManager';
import type { AdminFaqItem } from './PublicFaqsManager';
import { PublicPackagesManager } from './PublicPackagesManager';
import type { AdminPricingPackage } from './PublicPackagesManager';
import { PublicSiteSettingsManager } from './PublicSiteSettingsManager';
import type { SiteSettingsPayload } from './PublicSiteSettingsManager';

interface Slide {
    id: number;
    img: string;
    section: string;
    position: number;
}

interface Pride {
    id: number;
    img: string;
    name: string;
    text: string;
    text2: string;
    position: number;
}

interface Teacher {
    id: number;
    img: string;
    name: string;
    description: string;
    position: number;
}

interface PrideSubmissionItem {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    headline: string;
    testimonial: string;
    rating: number;
    img: string | null;
    status: string;
    created_at: string;
}

interface Props {
    slides: Slide[];
    prides: Pride[];
    teachers: Teacher[];
    miniTestConfig?: MiniTestConfig;
    scheduledCourses?: ScheduledCourseCandidate[];
    pricingPackages?: AdminPricingPackage[];
    faqs?: AdminFaqItem[];
    siteSettings?: SiteSettingsPayload;
    prideSubmissions?: PrideSubmissionItem[];
}

export default function LandingConfigIndex({
    slides = [],
    prides = [],
    teachers = [],
    miniTestConfig,
    scheduledCourses = [],
    pricingPackages = [],
    faqs = [],
    siteSettings,
    prideSubmissions = [],
}: Props) {
    // Slides state
    const [isUploadSlideOpen, setIsUploadSlideOpen] = useState(false);
    const [slideFile, setSlideFile] = useState<File | null>(null);
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Prides state
    const [isPrideModalOpen, setIsPrideModalOpen] = useState(false);
    const [editingPride, setEditingPride] = useState<Pride | null>(null);
    const [prideForm, setPrideForm] = useState({ name: '', text: '', text2: '' });
    const [prideFile, setPrideFile] = useState<File | null>(null);

    // Teachers state
    const [isTeacherModalOpen, setIsTeacherModalOpen] = useState(false);
    const [editingTeacher, setEditingTeacher] = useState<Teacher | null>(null);
    const [teacherForm, setTeacherForm] = useState({ name: '', description: '' });
    const [teacherFile, setTeacherFile] = useState<File | null>(null);
    const [triggeringReminders, setTriggeringReminders] = useState(false);

    const handleTriggerReminders = () => {
        setTriggeringReminders(true);
        router.post(
            '/admin/configuraciones/trigger-reminders',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Recordatorios ejecutados correctamente.');
                },
                onError: () => {
                    toast.error('No se pudieron ejecutar los recordatorios.');
                },
                onFinish: () => setTriggeringReminders(false),
            },
        );
    };

    // Handlers: Slides
    const handleUploadSlide = (e: React.FormEvent) => {
        e.preventDefault();

        if (!slideFile) {
return;
}

        setIsSubmitting(true);
        const formData = new FormData();
        formData.append('image', slideFile);

        router.post('/admin/configuraciones/upload', formData, {
            onSuccess: () => {
                setIsUploadSlideOpen(false);
                setSlideFile(null);
            },
            onFinish: () => setIsSubmitting(false),
        });
    };

    const handleDeleteSlide = (slide: Slide) => {
        if (!confirm('Â¿EstÃ¡s seguro de eliminar este slide?')) {
return;
}

        router.delete(`/admin/configuraciones/delete/${slide.id}`, { preserveScroll: true });
    };

    // Handlers: Prides
    const openCreatePride = () => {
        setEditingPride(null);
        setPrideForm({ name: '', text: '', text2: '' });
        setPrideFile(null);
        setIsPrideModalOpen(true);
    };

    const openEditPride = (pride: Pride) => {
        setEditingPride(pride);
        setPrideForm({ name: pride.name, text: pride.text, text2: pride.text2 });
        setPrideFile(null);
        setIsPrideModalOpen(true);
    };

    const handleSubmitPride = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        const formData = new FormData();
        formData.append('name', prideForm.name);
        formData.append('text', prideForm.text);
        formData.append('text2', prideForm.text2);

        if (prideFile) {
            formData.append('image', prideFile);
        }

        if (editingPride) {
            formData.append('_method', 'PUT');
            router.post(`/admin/configuraciones/pride/${editingPride.id}/update`, formData, {
                onSuccess: () => setIsPrideModalOpen(false),
                onFinish: () => setIsSubmitting(false),
            });
        } else {
            router.post('/admin/configuraciones/pride/upload', formData, {
                onSuccess: () => setIsPrideModalOpen(false),
                onFinish: () => setIsSubmitting(false),
            });
        }
    };

    const handleDeletePride = (pride: Pride) => {
        if (!confirm(`Â¿Eliminar orgullo Sapius de ${pride.name}?`)) {
return;
}

        router.delete(`/admin/configuraciones/pride/${pride.id}/delete`, { preserveScroll: true });
    };

    // Handlers: Teachers
    const openCreateTeacher = () => {
        setEditingTeacher(null);
        setTeacherForm({ name: '', description: '' });
        setTeacherFile(null);
        setIsTeacherModalOpen(true);
    };

    const openEditTeacher = (teacher: Teacher) => {
        setEditingTeacher(teacher);
        setTeacherForm({ name: teacher.name, description: teacher.description });
        setTeacherFile(null);
        setIsTeacherModalOpen(true);
    };

    const handleSubmitTeacher = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        const formData = new FormData();
        formData.append('name', teacherForm.name);
        formData.append('description', teacherForm.description);

        if (teacherFile) {
            formData.append('image', teacherFile);
        }

        if (editingTeacher) {
            formData.append('_method', 'PUT');
            router.post(`/admin/configuraciones/teacher/${editingTeacher.id}/update`, formData, {
                onSuccess: () => setIsTeacherModalOpen(false),
                onFinish: () => setIsSubmitting(false),
            });
        } else {
            router.post('/admin/configuraciones/teacher/upload', formData, {
                onSuccess: () => setIsTeacherModalOpen(false),
                onFinish: () => setIsSubmitting(false),
            });
        }
    };

    const handleDeleteTeacher = (teacher: Teacher) => {
        if (!confirm(`Â¿Eliminar docente ${teacher.name}?`)) {
return;
}

        router.delete(`/admin/configuraciones/teacher/${teacher.id}/delete`, { preserveScroll: true });
    };

    const getStorageUrl = (path: string) => {
        if (!path) {
return '';
}

        if (path.startsWith('http')) {
return path;
}

        return `/media/stream/${path}`;
    };

    return (
        <>
            <Head title="Configuraciones de la Plataforma - Landing" />

            <div className="w-full space-y-5 p-4 sm:p-6 lg:p-8">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#101E33] dark:text-neutral-100">
                            Configuraciones de Landing
                        </h1>
                        <p className="text-xs sm:text-sm text-neutral-500 mt-0.5">
                            Personaliza los banners principales, la secciÃ³n de testimonios de Orgullo Sapius, los perfiles docentes y el Mini-Test vocacional.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={triggeringReminders}
                        onClick={handleTriggerReminders}
                        className="h-9 rounded-lg flex items-center gap-2 self-start sm:self-auto"
                    >
                        <BellRing className="w-4 h-4 text-amber-600" />
                        {triggeringReminders ? 'Ejecutando...' : 'Ejecutar Recordatorios'}
                    </Button>
                </div>

                <LandingAdminNav active="slides" />

                <Tabs defaultValue="packages" className="space-y-6">
                    <TabsList className="bg-neutral-100 dark:bg-neutral-800 p-1 rounded-xl flex-wrap h-auto">
                        <TabsTrigger value="packages" className="flex items-center gap-2">
                            <Tag className="w-4 h-4 text-[#FF6B52]" />
                            Paquetes y Precios ({pricingPackages.length})
                        </TabsTrigger>
                        <TabsTrigger value="faqs" className="flex items-center gap-2">
                            <HelpCircle className="w-4 h-4" />
                            FAQs ({faqs.length})
                        </TabsTrigger>
                        <TabsTrigger value="site-settings" className="flex items-center gap-2">
                            <Settings className="w-4 h-4" />
                            Contacto, KPIs y Legales
                        </TabsTrigger>
                        <TabsTrigger value="slides" className="flex items-center gap-2">
                            <ImageIcon className="w-4 h-4" />
                            Slides ({slides.length})
                        </TabsTrigger>
                        <TabsTrigger value="prides" className="flex items-center gap-2">
                            <Award className="w-4 h-4" />
                            Orgullo Sapius ({prides.length})
                            {prideSubmissions.filter((s) => s.status === 'pending').length > 0 && (
                                <Badge className="ml-1 bg-[#FF6B52] text-white text-[10px]">
                                    {prideSubmissions.filter((s) => s.status === 'pending').length}
                                </Badge>
                            )}
                        </TabsTrigger>
                        <TabsTrigger value="teachers" className="flex items-center gap-2">
                            <GraduationCap className="w-4 h-4" />
                            Docentes ({teachers.length})
                        </TabsTrigger>
                        <TabsTrigger value="mini-test" className="flex items-center gap-2">
                            <Sparkles className="w-4 h-4 text-[#FF6B52]" />
                            Mini-Test
                        </TabsTrigger>
                    </TabsList>

                    {/* PACKAGES TAB */}
                    <TabsContent value="packages" className="space-y-5">
                        <PublicPackagesManager packages={pricingPackages} scheduledCourses={scheduledCourses} />
                    </TabsContent>

                    {/* FAQS TAB */}
                    <TabsContent value="faqs" className="space-y-5">
                        <PublicFaqsManager faqs={faqs} />
                    </TabsContent>

                    {/* SITE SETTINGS TAB */}
                    <TabsContent value="site-settings" className="space-y-5">
                        {siteSettings && <PublicSiteSettingsManager settings={siteSettings} />}
                    </TabsContent>

                    {/* SLIDES TAB */}
                    <TabsContent value="slides" className="space-y-5">
                        <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                            <div>
                                <h3 className="text-base sm:text-lg font-semibold text-[#101E33] dark:text-neutral-100">
                                    Banners del Slider Principal
                                </h3>
                                <p className="text-xs sm:text-sm text-neutral-500">
                                    ImÃ¡genes promocionales rotatorias mostradas en la cabecera del portal.
                                </p>
                            </div>
                            <Button
                                size="sm"
                                onClick={() => setIsUploadSlideOpen(true)}
                                className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white flex items-center gap-2 font-semibold shadow-xs self-start sm:self-auto"
                            >
                                <Plus className="w-4 h-4" /> Subir Imagen
                            </Button>
                        </div>

                        {slides.length === 0 ? (
                            <div className="text-center py-12 border border-dashed rounded-xl bg-neutral-50/50 dark:bg-neutral-900/30">
                                <ImageIcon className="w-12 h-12 text-neutral-400 mx-auto mb-3" />
                                <p className="text-neutral-600 dark:text-neutral-400 font-medium">No hay banners en el slider</p>
                                <Button onClick={() => setIsUploadSlideOpen(true)} variant="outline" className="mt-4">
                                    Subir primer banner
                                </Button>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                {slides.map((slide) => (
                                    <Card key={slide.id} className="overflow-hidden group hover:shadow-md transition">
                                        <div className="relative aspect-video bg-neutral-100 dark:bg-neutral-800 overflow-hidden">
                                            <img
                                                src={getStorageUrl(slide.img)}
                                                alt={`Slide ${slide.id}`}
                                                className="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                            />
                                        </div>
                                        <CardContent className="p-4 flex items-center justify-between">
                                            <span className="text-xs font-mono text-neutral-400">ID #{slide.id}</span>
                                            <Button
                                                onClick={() => handleDeleteSlide(slide)}
                                                variant="ghost"
                                                size="sm"
                                                className="text-red-600 hover:text-red-700 hover:bg-red-50 dark:hover:bg-red-950/40"
                                            >
                                                <Trash2 className="w-4 h-4 mr-1.5" /> Eliminar
                                            </Button>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </TabsContent>

                    {/* PRIDES TAB */}
                    <TabsContent value="prides" className="space-y-5">
                        {prideSubmissions.length > 0 && (
                            <Card className="border-[#FF6B52]/40 bg-[#FFF7F2]/40 dark:bg-neutral-900">
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base flex items-center gap-2">
                                        <Award className="w-4 h-4 text-[#FF6B52]" />
                                        Bandeja de Solicitudes "Quiero ser parte de Orgullo Sapius"
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Revisa los testimonios enviados desde la landing pÃºblica y publÃ­calos con un clic.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {prideSubmissions.map((sub) => (
                                        <div key={sub.id} className="rounded-xl border bg-white dark:bg-neutral-950 p-4 space-y-2.5">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <div className="font-bold text-sm">{sub.name}</div>
                                                    <div className="text-xs text-[#FF6B52] font-semibold">{sub.headline}</div>
                                                    {(sub.email || sub.phone) && (
                                                        <div className="text-[11px] text-neutral-400">{[sub.email, sub.phone].filter(Boolean).join(' â€¢ ')}</div>
                                                    )}
                                                </div>
                                                <Badge variant={sub.status === 'approved' ? 'default' : 'secondary'} className="text-[10px]">
                                                    {sub.status === 'approved' ? 'Publicado' : 'Pendiente'}
                                                </Badge>
                                            </div>
                                            <p className="text-xs text-neutral-600 dark:text-neutral-300 bg-neutral-50 dark:bg-neutral-900 p-2.5 rounded-lg">
                                                "{sub.testimonial}"
                                            </p>
                                            <div className="flex items-center justify-end gap-2 pt-1">
                                                {sub.status !== 'approved' && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className="h-8 bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1"
                                                        onClick={() =>
                                                            router.post(`/admin/configuraciones/pride-submissions/${sub.id}/approve`, {}, {
                                                                preserveScroll: true,
                                                                onSuccess: () => toast.success('Publicado en Orgullo Sapius.'),
                                                            })
                                                        }
                                                    >
                                                        <CheckCircle2 className="w-3.5 h-3.5" /> Aprobar y Publicar
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="h-8 text-red-600 hover:text-red-700 text-xs"
                                                    onClick={() => {
                                                        if (confirm('Â¿Eliminar esta solicitud?')) {
                                                            router.delete(`/admin/configuraciones/pride-submissions/${sub.id}`, { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                            <div>
                                <h3 className="text-base sm:text-lg font-semibold text-[#101E33] dark:text-neutral-100">
                                    Testimonios Orgullo Sapius
                                </h3>
                                <p className="text-xs sm:text-sm text-neutral-500">
                                    Alumnos admitidos y casos de Ã©xito compartidos con la comunidad.
                                </p>
                            </div>
                            <Button
                                size="sm"
                                onClick={openCreatePride}
                                className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white flex items-center gap-2 font-semibold shadow-xs self-start sm:self-auto"
                            >
                                <Plus className="w-4 h-4" /> Agregar Orgullo
                            </Button>
                        </div>

                        {prides.length === 0 ? (
                            <div className="text-center py-12 border border-dashed rounded-xl bg-neutral-50/50 dark:bg-neutral-900/30">
                                <Award className="w-12 h-12 text-neutral-400 mx-auto mb-3" />
                                <p className="text-neutral-600 dark:text-neutral-400 font-medium">No hay registros de Orgullo Sapius</p>
                                <Button onClick={openCreatePride} variant="outline" className="mt-4">
                                    Agregar primer testimonio
                                </Button>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                {prides.map((pride) => (
                                    <Card key={pride.id} className="hover:shadow-md transition">
                                        <CardHeader className="pb-3 flex flex-row items-center gap-4 space-y-0">
                                            <img
                                                src={getStorageUrl(pride.img)}
                                                alt={pride.name}
                                                className="w-14 h-14 rounded-full object-cover border-2 border-amber-200"
                                            />
                                            <div className="overflow-hidden">
                                                <CardTitle className="text-base truncate">{pride.name}</CardTitle>
                                                <CardDescription className="text-xs truncate">{pride.text}</CardDescription>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="pt-0 space-y-3">
                                            <p className="text-sm text-neutral-600 dark:text-neutral-300 line-clamp-3 bg-neutral-50 dark:bg-neutral-900/50 p-3 rounded-lg">
                                                "{pride.text2}"
                                            </p>
                                            <div className="flex items-center justify-end gap-2 pt-2 border-t">
                                                <Button onClick={() => openEditPride(pride)} variant="ghost" size="sm">
                                                    <Edit className="w-4 h-4 mr-1" /> Editar
                                                </Button>
                                                <Button
                                                    onClick={() => handleDeletePride(pride)}
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-red-600 hover:text-red-700"
                                                >
                                                    <Trash2 className="w-4 h-4" />
                                                </Button>
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </TabsContent>

                    {/* TEACHERS TAB */}
                    <TabsContent value="teachers" className="space-y-5">
                        <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                            <div>
                                <h3 className="text-base sm:text-lg font-semibold text-[#101E33] dark:text-neutral-100">
                                    Docentes y Profesores
                                </h3>
                                <p className="text-xs sm:text-sm text-neutral-500">
                                    Especialistas mÃ©dicos y profesores destacados en la plataforma.
                                </p>
                            </div>
                            <Button
                                size="sm"
                                onClick={openCreateTeacher}
                                className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white flex items-center gap-2 font-semibold shadow-xs self-start sm:self-auto"
                            >
                                <Plus className="w-4 h-4" /> Agregar Docente
                            </Button>
                        </div>

                        {teachers.length === 0 ? (
                            <div className="text-center py-12 border border-dashed rounded-xl bg-neutral-50/50 dark:bg-neutral-900/30">
                                <GraduationCap className="w-12 h-12 text-neutral-400 mx-auto mb-3" />
                                <p className="text-neutral-600 dark:text-neutral-400 font-medium">No hay docentes registrados</p>
                                <Button onClick={openCreateTeacher} variant="outline" className="mt-4">
                                    Agregar primer docente
                                </Button>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                {teachers.map((teacher) => (
                                    <Card key={teacher.id} className="hover:shadow-md transition">
                                        <CardHeader className="pb-3 flex flex-row items-center gap-4 space-y-0">
                                            <img
                                                src={getStorageUrl(teacher.img)}
                                                alt={teacher.name}
                                                className="w-14 h-14 rounded-full object-cover border-2 border-purple-200"
                                            />
                                            <div className="overflow-hidden">
                                                <CardTitle className="text-base truncate">{teacher.name}</CardTitle>
                                                <CardDescription className="text-xs">Especialista Docente</CardDescription>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="pt-0 space-y-3">
                                            <p className="text-sm text-neutral-600 dark:text-neutral-300 line-clamp-3 bg-neutral-50 dark:bg-neutral-900/50 p-3 rounded-lg">
                                                {teacher.description}
                                            </p>
                                            <div className="flex items-center justify-end gap-2 pt-2 border-t">
                                                <Button onClick={() => openEditTeacher(teacher)} variant="ghost" size="sm">
                                                    <Edit className="w-4 h-4 mr-1" /> Editar
                                                </Button>
                                                <Button
                                                    onClick={() => handleDeleteTeacher(teacher)}
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-red-600 hover:text-red-700"
                                                >
                                                    <Trash2 className="w-4 h-4" />
                                                </Button>
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </TabsContent>

                    {/* MINI-TEST TAB */}
                    <TabsContent value="mini-test" className="space-y-6">
                        <MiniTestConfigManager
                            config={miniTestConfig}
                            scheduledCourses={scheduledCourses}
                        />
                    </TabsContent>
                </Tabs>
            </div>

            {/* MODAL: Upload Slide */}
            <Dialog open={isUploadSlideOpen} onOpenChange={setIsUploadSlideOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Subir Banner Principal</DialogTitle>
                        <DialogDescription>
                            Selecciona una imagen para agregar al slider de la pÃ¡gina de inicio.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleUploadSlide} className="space-y-4">
                        <div>
                            <Label htmlFor="slideImage">Imagen del Slide</Label>
                            <Input
                                id="slideImage"
                                type="file"
                                accept="image/*"
                                required
                                onChange={(e) => setSlideFile(e.target.files?.[0] || null)}
                                className="mt-1"
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsUploadSlideOpen(false)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={isSubmitting || !slideFile} className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold">
                                {isSubmitting ? 'Subiendo...' : 'Subir Banner'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL: Pride (Create/Edit) */}
            <Dialog open={isPrideModalOpen} onOpenChange={setIsPrideModalOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{editingPride ? 'Editar Orgullo Sapius' : 'Agregar Orgullo Sapius'}</DialogTitle>
                        <DialogDescription>
                            Registra un alumno destacado o testimonio de admisiÃ³n.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmitPride} className="space-y-4">
                        <div>
                            <Label htmlFor="prideName">Nombre del Estudiante</Label>
                            <Input
                                id="prideName"
                                value={prideForm.name}
                                onChange={(e) => setPrideForm({ ...prideForm, name: e.target.value })}
                                required
                                placeholder="Ej. Dra. MarÃ­a PÃ©rez"
                                className="mt-1"
                            />
                        </div>
                        <div>
                            <Label htmlFor="prideText">Texto 1 (Universidad / Especialidad)</Label>
                            <Input
                                id="prideText"
                                value={prideForm.text}
                                onChange={(e) => setPrideForm({ ...prideForm, text: e.target.value })}
                                required
                                placeholder="Ej. Admitida en Medicina UNAM"
                                className="mt-1"
                            />
                        </div>
                        <div>
                            <Label htmlFor="prideText2">Texto 2 (Testimonio / Comentario)</Label>
                            <Textarea
                                id="prideText2"
                                value={prideForm.text2}
                                onChange={(e) => setPrideForm({ ...prideForm, text2: e.target.value })}
                                required
                                placeholder="Escribe el testimonio o mensaje del alumno..."
                                className="mt-1"
                                rows={3}
                            />
                        </div>
                        <div>
                            <Label htmlFor="prideFile">Foto de perfil {editingPride && '(opcional si no cambia)'}</Label>
                            <Input
                                id="prideFile"
                                type="file"
                                accept="image/*"
                                required={!editingPride}
                                onChange={(e) => setPrideFile(e.target.files?.[0] || null)}
                                className="mt-1"
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsPrideModalOpen(false)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={isSubmitting} className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold">
                                {isSubmitting ? 'Guardando...' : (editingPride ? 'Guardar Cambios' : 'Registrar Orgullo')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL: Teacher (Create/Edit) */}
            <Dialog open={isTeacherModalOpen} onOpenChange={setIsTeacherModalOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{editingTeacher ? 'Editar Docente' : 'Agregar Docente'}</DialogTitle>
                        <DialogDescription>
                            Gestiona el perfil de los docentes mostrados pÃºblicamente.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmitTeacher} className="space-y-4">
                        <div>
                            <Label htmlFor="teacherName">Nombre del Docente</Label>
                            <Input
                                id="teacherName"
                                value={teacherForm.name}
                                onChange={(e) => setTeacherForm({ ...teacherForm, name: e.target.value })}
                                required
                                placeholder="Ej. Dr. Carlos Mendoza"
                                className="mt-1"
                            />
                        </div>
                        <div>
                            <Label htmlFor="teacherDescription">DescripciÃ³n / BiografÃ­a</Label>
                            <Textarea
                                id="teacherDescription"
                                value={teacherForm.description}
                                onChange={(e) => setTeacherForm({ ...teacherForm, description: e.target.value })}
                                required
                                placeholder="Especialidad, trayectoria o materias impartidas..."
                                className="mt-1"
                                rows={3}
                            />
                        </div>
                        <div>
                            <Label htmlFor="teacherFile">Foto de perfil {editingTeacher && '(opcional si no cambia)'}</Label>
                            <Input
                                id="teacherFile"
                                type="file"
                                accept="image/*"
                                required={!editingTeacher}
                                onChange={(e) => setTeacherFile(e.target.files?.[0] || null)}
                                className="mt-1"
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsTeacherModalOpen(false)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={isSubmitting} className="h-9 rounded-lg bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold">
                                {isSubmitting ? 'Guardando...' : (editingTeacher ? 'Guardar Cambios' : 'Registrar Docente')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

LandingConfigIndex.layout = (page: any) => (
    <AppLayout breadcrumbs={[
        { title: 'Panel de Control', href: '/admin' },
        { title: 'Configuraciones', href: '/admin/configuraciones' },
        { title: 'Landing', href: '/admin/configuraciones' },
    ]}>
        {page}
    </AppLayout>
);
