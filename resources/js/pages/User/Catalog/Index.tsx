import { Head, Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import {
    Search,
    BookOpen,
    Layers,
    ArrowRight,
    Star,
    Clock,
    ShoppingCart,
    CheckCircle,
    FileText,
    Gamepad2,
    ChevronDown,
    ChevronUp,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { GuidedTour } from '@/components/GuidedTour';
import MathHtml from '@/components/MathHtml';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { stripHtml } from '@/lib/utils';

interface Course {
    id: number;
    course_id: number;
    title: string;
    category: string;
    instructor: string;
    price: number | string;
    image: string | null;
    description: string | null;
    modules_count: number;
    lessons_count: number;
    start_date: string | null;
    modality?: 'synchronous' | 'asynchronous';
    is_asynchronous?: boolean;
    has_zoom_advisories?: boolean;
    includes_physical_material?: boolean;
    msi?: {
        enabled: boolean;
        maxMonths: number;
        minMonthlyAmount: number;
        months: number[];
    } | null;
}

interface CategoryItem {
    id: number;
    name: string;
}

interface Props {
    courses: Course[];
    categories: CategoryItem[];
    activeTab?: string;
    title?: string;
}

const TAB_CONFIG: Record<
    string,
    {
        badge: string;
        headlinePrefix: string;
        headlineAccent: string;
        subtitle: string;
        emptyLabel: string;
    }
> = {
    cursos: {
        badge: 'Catálogo de Cursos',
        headlinePrefix: 'Potencia tu',
        headlineAccent: 'Futuro Académico',
        subtitle:
            'Descubre cursos especializados de preparación diseñados por expertos para asegurar tu éxito profesional.',
        emptyLabel: 'No hay cursos disponibles',
    },
    guias: {
        badge: 'Guías de Estudio',
        headlinePrefix: 'Material',
        headlineAccent: 'Especializado Sapius',
        subtitle:
            'Accede a nuestras guías de estudio estructuradas por especialistas para reforzar cada tema clave del examen.',
        emptyLabel: 'No hay guías de estudio disponibles',
    },
    simuladores: {
        badge: 'Simuladores de Examen',
        headlinePrefix: 'Practica como en el',
        headlineAccent: 'Examen Real',
        subtitle:
            'Entrena con simuladores cronometrados y retroalimentación detallada para dominar cada área evaluada.',
        emptyLabel: 'No hay simuladores disponibles',
    },
};

export default function Catalog({
    courses = [],
    categories = [],
    activeTab = 'cursos',
    title = 'Cursos Disponibles',
}: Props) {
    const [searchTerm, setSearchTerm] = useState('');
    const [selectedCategory, setSelectedCategory] = useState('all');
    const [expandedCards, setExpandedCards] = useState<Record<number, boolean>>({});

    const toggleCardDescription = (courseId: number) => {
        setExpandedCards((prev) => ({
            ...prev,
            [courseId]: !prev[courseId],
        }));
    };

    const tabMeta = TAB_CONFIG[activeTab] || TAB_CONFIG.cursos;

    const filteredCourses = courses.filter((course) => {
        const matchesSearch = course.title
            .toLowerCase()
            .includes(searchTerm.toLowerCase());
        const matchesCategory =
            selectedCategory === 'all' || course.category === selectedCategory;

        return matchesSearch && matchesCategory;
    });

    return (
        <>
            <Head title={title} />

            <div className="w-full space-y-10 px-4 py-8 sm:px-6 lg:px-8">
                {/* Navigation Tabs between /alumno/cursos, /alumno/guias, /alumno/simuladores */}
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 className="text-2xl font-black tracking-tight text-brand-navy uppercase">
                            {title}
                        </h2>
                        <p className="text-xs font-medium text-neutral-500">
                            Explora los programas disponibles para inscripción inmediata
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <GuidedTour
                            storageKey="sapius_tour_catalog"
                            variant="outline"
                            steps={[
                                {
                                    selector: '[data-tour="catalog-tabs"]',
                                    title: 'Elige tu tipo de programa',
                                    description: 'Alterna fácilmente entre Cursos completos, Guías de estudio digitales y Simuladores.',
                                },
                                {
                                    title: 'Filtra y elige tu cohorte',
                                    description: 'Busca por nombre o categoría y haz clic en cualquier tarjeta para ver el detalle o inscribirte con tarjeta o MSI.',
                                },
                            ]}
                        />
                        <div data-tour="catalog-tabs" className="inline-flex rounded-2xl border border-neutral-200 bg-neutral-100/80 p-1">
                        <Link
                            href="/alumno/cursos"
                            className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black tracking-wider uppercase transition-all ${
                                activeTab === 'cursos'
                                    ? 'bg-brand-navy text-white shadow-sm'
                                    : 'text-neutral-600 hover:text-brand-navy'
                            }`}
                        >
                            <BookOpen className="h-3.5 w-3.5" />
                            Cursos
                        </Link>
                        <Link
                            href="/alumno/guias"
                            className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black tracking-wider uppercase transition-all ${
                                activeTab === 'guias'
                                    ? 'bg-brand-navy text-white shadow-sm'
                                    : 'text-neutral-600 hover:text-brand-navy'
                            }`}
                        >
                            <FileText className="h-3.5 w-3.5" />
                            Guías
                        </Link>
                        <Link
                            href="/alumno/simuladores"
                            className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black tracking-wider uppercase transition-all ${
                                activeTab === 'simuladores'
                                    ? 'bg-brand-navy text-white shadow-sm'
                                    : 'text-neutral-600 hover:text-brand-navy'
                            }`}
                        >
                            <Gamepad2 className="h-3.5 w-3.5" />
                            Simuladores
                        </Link>
                        </div>
                    </div>
                </div>

                {/* Hero Header */}
                <div className="relative overflow-hidden rounded-[3rem] bg-brand-navy p-8 shadow-2xl md:p-16">
                    <div className="absolute top-[-20%] right-[-10%] h-96 w-96 rounded-full bg-brand-coral/20 blur-[100px]" />
                    <div className="absolute bottom-[-20%] left-[-10%] h-96 w-96 rounded-full bg-brand-cyan/10 blur-[100px]" />

                    <div className="relative z-10 max-w-2xl space-y-6">
                        <motion.div
                            initial={{ opacity: 0, x: -20 }}
                            animate={{ opacity: 1, x: 0 }}
                            className="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/10 px-4 py-2 backdrop-blur-md"
                        >
                            <Star className="h-4 w-4 fill-brand-coral text-brand-coral" />
                            <span className="text-[10px] font-black tracking-widest text-white/80 uppercase">
                                {tabMeta.badge}
                            </span>
                        </motion.div>

                        <motion.h1
                            initial={{ opacity: 0, y: 20 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ delay: 0.1 }}
                            className="text-4xl leading-tight font-black tracking-tighter text-white uppercase md:text-6xl"
                        >
                            {tabMeta.headlinePrefix} <br />
                            <span className="text-brand-coral italic">
                                {tabMeta.headlineAccent}
                            </span>
                        </motion.h1>

                        <motion.p
                            initial={{ opacity: 0, y: 20 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ delay: 0.2 }}
                            className="max-w-md text-lg font-medium text-white/60"
                        >
                            {tabMeta.subtitle}
                        </motion.p>
                    </div>
                </div>

                {/* Filters Row */}
                <div className="flex flex-col items-center justify-between gap-6 border-b border-gray-100 pb-4 md:flex-row">
                    <div className="group relative w-full md:w-96">
                        <Search className="absolute top-1/2 left-4 h-5 w-5 -translate-y-1/2 text-gray-400 transition-colors group-focus-within:text-brand-navy" />
                        <Input
                            placeholder="Buscar en el catálogo..."
                            className="h-14 rounded-2xl border-2 border-gray-100 pl-12 font-bold transition-all focus-visible:border-brand-navy focus-visible:ring-brand-navy"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                        />
                    </div>

                    <div className="scrollbar-hide flex w-full items-center gap-3 overflow-x-auto pb-2 md:w-auto md:pb-0">
                        <Button
                            variant={selectedCategory === 'all' ? 'default' : 'outline'}
                            onClick={() => setSelectedCategory('all')}
                            className={`rounded-full px-6 text-[10px] font-black tracking-widest uppercase ${
                                selectedCategory === 'all' ? 'bg-brand-navy' : 'border-2'
                            }`}
                        >
                            Todos
                        </Button>
                        {categories.map((cat) => (
                            <Button
                                key={cat.id}
                                variant={
                                    selectedCategory === cat.name ? 'default' : 'outline'
                                }
                                onClick={() => setSelectedCategory(cat.name)}
                                className={`rounded-full px-6 text-[10px] font-black tracking-widest uppercase ${
                                    selectedCategory === cat.name
                                        ? 'bg-brand-navy'
                                        : 'border-2'
                                }`}
                            >
                                {cat.name}
                            </Button>
                        ))}
                    </div>
                </div>

                {/* Catalog Grid */}
                {filteredCourses.length > 0 ? (
                    <div className="grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-3">
                        {filteredCourses.map((course, index) => {
                            const plainDesc = stripHtml(course.description);
                            const isLongDescription = plainDesc.length > 210;
                            const isExpanded = Boolean(expandedCards[course.id]);
                            const formattedPrice = Number(course.price).toLocaleString('es-MX', {
                                minimumFractionDigits: Number(course.price) % 1 === 0 ? 0 : 2,
                                maximumFractionDigits: 2,
                            });

                            return (
                                <motion.div
                                    key={course.id}
                                    initial={{ opacity: 0, y: 20 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    transition={{ delay: index * 0.05 }}
                                    className="group flex flex-col overflow-hidden rounded-[2rem] border border-neutral-200/80 bg-white shadow-lg shadow-neutral-200/40 transition-all duration-300 hover:border-brand-navy/15 hover:shadow-xl hover:shadow-brand-navy/10 dark:border-neutral-800 dark:bg-neutral-900 dark:shadow-none"
                                >
                                    {/* Course Image: aspect-video (16:9) sin capa oscura para mostrar el arte completo y badges en esquinas derechas libres */}
                                    <div className="relative aspect-video w-full overflow-hidden bg-brand-navy">
                                        {course.image && (
                                            <div
                                                aria-hidden="true"
                                                className="pointer-events-none absolute inset-0 scale-110 bg-cover bg-center opacity-30 blur-xl"
                                                style={{
                                                    backgroundImage: `url(${
                                                        course.image.startsWith('http')
                                                            ? course.image
                                                            : `/media/stream/${course.image}`
                                                    })`,
                                                }}
                                            />
                                        )}
                                        <img
                                            src={
                                                course.image
                                                    ? course.image.startsWith('http')
                                                        ? course.image
                                                        : `/media/stream/${course.image}`
                                                    : '/img/brand2026/card-simuladores.png'
                                            }
                                            alt={course.title}
                                            draggable={false}
                                            className="relative z-10 h-full w-full object-contain select-none transition-transform duration-500 group-hover:scale-[1.015]"
                                            onError={(e) => {
                                                const target = e.currentTarget;
                                                target.onerror = null;
                                                target.src = '/img/brand2026/card-simuladores.png';
                                            }}
                                        />
                                        <div className="absolute top-3 right-3 z-20">
                                            <span className="inline-flex items-center rounded-full border border-white/25 bg-white/95 px-3 py-1 text-[9px] font-black tracking-widest text-brand-navy uppercase shadow-md backdrop-blur-md">
                                                {course.category}
                                            </span>
                                        </div>
                                        <div className="absolute right-3 bottom-3 z-20">
                                            <div className="rounded-xl bg-brand-coral px-3.5 py-1.5 shadow-lg ring-2 ring-white/50">
                                                <span className="text-base font-black tracking-tight text-white">
                                                    ${formattedPrice}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Course Content */}
                                    <div className="flex flex-1 flex-col space-y-5 p-6 sm:p-7">
                                        <div className="space-y-3.5">
                                            <h3 className="text-lg leading-snug font-black tracking-tight text-brand-navy uppercase transition-colors group-hover:text-brand-coral sm:text-xl dark:text-neutral-100">
                                                {course.title}
                                            </h3>

                                            {/* Rich formatted description with Ver más / Ver menos */}
                                            <div>
                                                {course.description && plainDesc.length > 0 ? (
                                                    <>
                                                        <div
                                                            className={`relative overflow-hidden transition-all duration-300 ${
                                                                !isExpanded && isLongDescription
                                                                    ? 'max-h-36'
                                                                    : 'max-h-none'
                                                            }`}
                                                        >
                                                            <MathHtml
                                                                html={course.description}
                                                                className="text-xs leading-relaxed text-slate-600 dark:text-neutral-300 [&>p]:mb-2 [&>p:last-child]:mb-0 [&>ul]:my-2 [&>ul]:ml-4 [&>ul]:list-disc [&>ul]:space-y-1 [&>ol]:my-2 [&>ol]:ml-4 [&>ol]:list-decimal [&>ol]:space-y-1 [&_li>p]:mb-0 [&>strong]:font-bold [&>strong]:text-slate-800 dark:[&>strong]:text-neutral-100 [&_strong]:font-bold [&_strong]:text-slate-800 dark:[&_strong]:text-neutral-100 [&>b]:font-bold [&_b]:font-bold [&>a]:text-brand-coral [&>a]:underline"
                                                            />
                                                            {!isExpanded && isLongDescription && (
                                                                <div className="pointer-events-none absolute inset-x-0 bottom-0 h-10 bg-gradient-to-t from-white to-transparent dark:from-neutral-900" />
                                                            )}
                                                        </div>
                                                        {isLongDescription && (
                                                            <button
                                                                type="button"
                                                                onClick={() => toggleCardDescription(course.id)}
                                                                className="mt-2 inline-flex cursor-pointer items-center gap-1 text-xs font-extrabold text-brand-coral transition-colors hover:text-brand-navy dark:hover:text-white"
                                                            >
                                                                {isExpanded ? (
                                                                    <>
                                                                        Ver menos
                                                                        <ChevronUp className="h-3.5 w-3.5" />
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        Ver más detalles
                                                                        <ChevronDown className="h-3.5 w-3.5" />
                                                                    </>
                                                                )}
                                                            </button>
                                                        )}
                                                    </>
                                                ) : (
                                                    <p className="text-xs text-slate-400">
                                                        Sin descripción disponible por el momento.
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-1.5 pt-1">
                                                {course.is_asynchronous ? (
                                                    <span className="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                                                        100% Asincrónico
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-[10px] font-bold text-sky-700">
                                                        Asesorías Zoom en vivo
                                                    </span>
                                                )}
                                                {course.includes_physical_material && (
                                                    <span className="inline-flex items-center rounded-full border border-teal-200 bg-teal-50 px-2.5 py-0.5 text-[10px] font-bold text-teal-700">
                                                        Incluye material físico
                                                    </span>
                                                )}
                                            </div>
                                            {course.msi?.enabled && (
                                                <div className="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-[11px] font-bold text-indigo-700">
                                                    <span>
                                                        Hasta {course.msi.maxMonths} MSI · desde $
                                                        {course.msi.minMonthlyAmount.toLocaleString('es-MX', {
                                                            minimumFractionDigits: 2,
                                                        })}
                                                        /mes
                                                    </span>
                                                </div>
                                            )}
                                        </div>

                                        {/* Stats */}
                                        <div className="mt-auto flex items-center gap-6 border-t border-gray-100 pt-5 dark:border-neutral-800">
                                            <div className="flex items-center gap-2">
                                                <Layers className="h-4 w-4 text-brand-blue" />
                                                <span className="text-[10px] font-black tracking-widest text-gray-400 uppercase">
                                                    {course.modules_count} Módulos
                                                </span>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <BookOpen className="h-4 w-4 text-brand-blue" />
                                                <span className="text-[10px] font-black tracking-widest text-gray-400 uppercase">
                                                    {course.lessons_count} Lecciones
                                                </span>
                                            </div>
                                        </div>

                                        <Link
                                            href={`/alumno/checkout/${course.id}`}
                                            className="w-full"
                                        >
                                            <Button className="group/btn h-12 w-full rounded-2xl bg-brand-navy text-xs font-black tracking-widest uppercase shadow-lg shadow-brand-navy/10 hover:bg-brand-navy/90">
                                                Inscribirme Ahora
                                                <ArrowRight className="ml-2 h-4 w-4 transition-transform group-hover/btn:translate-x-1" />
                                            </Button>
                                        </Link>
                                    </div>
                                </motion.div>
                            );
                        })}
                    </div>
                ) : (
                    <div className="space-y-6 py-24 text-center">
                        <div className="inline-flex h-24 w-24 items-center justify-center rounded-full bg-gray-50">
                            <BookOpen className="h-10 w-10 text-gray-200" />
                        </div>
                        <div className="space-y-2">
                            <h3 className="text-2xl font-black text-brand-navy uppercase">
                                {tabMeta.emptyLabel}
                            </h3>
                            <p className="font-medium text-gray-500 italic">
                                Intenta ajustando los filtros de búsqueda o revisa otra sección del catálogo.
                            </p>
                        </div>
                    </div>
                )}

                {/* Benefits Section */}
                <div className="grid grid-cols-1 gap-10 rounded-[3rem] border border-brand-cyan/10 bg-brand-cyan/5 p-8 md:grid-cols-3 md:p-12">
                    <div className="flex items-start gap-4">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white shadow-xl">
                            <CheckCircle className="h-6 w-6 text-brand-cyan" />
                        </div>
                        <div>
                            <h4 className="mb-2 font-black tracking-tight text-brand-navy uppercase">
                                Acceso garantizado
                            </h4>
                            <p className="text-xs font-medium text-gray-500">
                                Estudia a tu ritmo durante la vigencia completa de tu programa
                                adquirido.
                            </p>
                        </div>
                    </div>
                    <div className="flex items-start gap-4">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white shadow-xl">
                            <Clock className="h-6 w-6 text-brand-cyan" />
                        </div>
                        <div>
                            <h4 className="mb-2 font-black tracking-tight text-brand-navy uppercase">
                                Soporte continuo
                            </h4>
                            <p className="text-xs font-medium text-gray-500">
                                Nuestro equipo de expertos está siempre listo para resolver tus
                                dudas académicas.
                            </p>
                        </div>
                    </div>
                    <div className="flex items-start gap-4">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white shadow-xl">
                            <ShoppingCart className="h-6 w-6 text-brand-cyan" />
                        </div>
                        <div>
                            <h4 className="mb-2 font-black tracking-tight text-brand-navy uppercase">
                                Pago Seguro
                            </h4>
                            <p className="text-xs font-medium text-gray-500">
                                Transacciones protegidas con los más altos estándares de
                                seguridad.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

Catalog.layout = (page: ReactElement<{ title?: string; activeTab?: string }>) => {
    const title = page.props?.title || 'Catálogo';
    const activeTab = page.props?.activeTab || 'cursos';
    const href =
        activeTab === 'guias'
            ? '/alumno/guias'
            : activeTab === 'simuladores'
              ? '/alumno/simuladores'
              : '/alumno/cursos';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Panel de Alumno', href: '/alumno' },
                { title, href },
            ]}
        >
            {page}
        </AppLayout>
    );
};
