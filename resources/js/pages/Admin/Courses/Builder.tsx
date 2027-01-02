/**
 * Constructor curricular interactivo (Admin e Instructor vía `routePrefix`).
 * Permite gestionar módulos, lecciones, reordenamiento drag-and-drop, subida de videos por chunks,
 * multimedia, evaluaciones/reactivos, importación Excel, tareas y programación de contenido.
 */
import { Head, Link, useForm, usePage, router } from '@inertiajs/react';
import {
    DndContext,
    closestCenter,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
    type DragEndEvent,
} from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    verticalListSortingStrategy,
    useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import axios from 'axios';
import { AnimatePresence, motion } from 'framer-motion';
import {
    Plus,
    BookOpen,
    FileText,
    HelpCircle,
    ChevronRight,
    ChevronUp,
    ChevronDown,
    Layout,
    ArrowLeft,
    Save,
    Trash2,
    Settings,
    Eye,
    CheckCircle2,
    Video,
    Image as ImageIcon,
    Link as LinkIcon,
    File as FileIcon,
    Play,
    Pencil,
    X,
    AlertCircle,
    CheckCircle,
    ShieldAlert,
    Clock,
    Download,
    UploadCloud,
    GripVertical,
    ExternalLink,
} from 'lucide-react';
import type { ReactElement, ReactNode } from 'react';
import { useState, useMemo, useEffect, useRef } from 'react';
import RichTextEditor from '@/components/editor/RichTextEditor';
import MathHtml from '@/components/MathHtml';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
    DialogFooter,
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
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import {
    cn,
    formatLessonTitle,
    getEmbedVideoUrl,
    isEmptyRichHtml,
    normalizeOptionalRichHtml,
} from '@/lib/utils';
import ContentSchedulingModal from './Partials/ContentSchedulingModal';

interface Answer {
    id?: number;
    text: string;
    is_correct: boolean;
    image?: string | null;
    imagen?: string | null;
}

interface Question {
    id: number;
    slug?: string | null;
    text: string;
    explanation: string | null;
    points: number | string;
    image?: string | null;
    imagen?: string | null;
    answers: Answer[];
}

interface Quiz {
    id: number;
    title: string;
    description?: string | null;
    descripcion?: string | null;
    type: string;
    time_limit: string | number | null;
    attempts_allowed: number;
    passing_score: number;
    tiempo_caducidad?: string | null;
    tiempo_vigencia?: string | null;
    feedback_scope?: 'incorrect_only' | 'all' | 'correct_only' | 'none' | null;
    prevent_backtrack?: boolean;
    shuffle_questions?: boolean;
    shuffle_answers?: boolean;
    is_scheduled: boolean;
    available_at: string | null;
    expires_at: string | null;
    questions: Question[];
}

interface Homework {
    id?: number;
    title: string;
    description: string;
    points: number;
}

interface Media {
    id: number;
    title: string;
    file_type: string;
    file_path: string;
    is_downloadable: boolean;
    tipo?: string;
    ruta?: string;
    url?: string;
}

interface Lesson {
    id: number;
    title: string;
    image?: string | null;
    content: string | null;
    summary?: string | null;
    homework_title?: string | null;
    homework_points?: number | null;
    is_active: boolean;
    is_scheduled: boolean;
    available_at: string | null;
    expires_at: string | null;
    media: Media[];
    quizzes: Quiz[];
    homeworkAssignments?: Homework[];
    homework_assignments?: Homework[];
}

interface Module {
    id: number;
    title: string;
    image: string | null;
    content?: string | null;
    description?: string | null;
    position?: number;
    posicion?: number;
    is_active: boolean;
    is_scheduled: boolean;
    available_at: string | null;
    expires_at: string | null;
    media?: Media[];
    quizzes?: Quiz[];
    lessons: Lesson[];
}

function resolveModuleImageUrl(image?: string | null): string | null {
    if (!image) {
        return null;
    }
    if (
        /^(https?:)?\/\//.test(image) ||
        image.startsWith('/') ||
        image.startsWith('blob:')
    ) {
        return image;
    }

    return `/cursos/image/${encodeURIComponent(image)}`;
}

// === Subcomponentes de Arrastre y Utilidades ===

function SortableBuilderModuleItem({
    moduleId,
    className,
    children,
}: {
    moduleId: number;
    className?: string;
    children: (dragHandleProps: {
        attributes: ReturnType<typeof useSortable>['attributes'];
        listeners: ReturnType<typeof useSortable>['listeners'];
    }) => ReactNode;
}) {
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: moduleId });

    const style = {
        transform: CSS.Transform.toString(transform),
        transition,
        zIndex: isDragging ? 20 : undefined,
    };

    return (
        <AccordionItem
            ref={setNodeRef}
            style={style}
            value={`module-${moduleId}`}
            className={cn(className, isDragging && 'opacity-80 shadow-xl ring-2 ring-brand-blue/30')}
        >
            {children({ attributes, listeners })}
        </AccordionItem>
    );
}

function SortableBuilderLessonItem({
    lesson,
    isSelected,
    onSelect,
    onEdit,
    onDelete,
}: {
    lesson: Lesson;
    isSelected: boolean;
    onSelect: () => void;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: lesson.id });

    const style = {
        transform: CSS.Transform.toString(transform),
        transition,
        zIndex: isDragging ? 20 : undefined,
    };

    return (
        <div
            ref={setNodeRef}
            style={style}
            className={cn('group/lesson relative', isDragging && 'opacity-80')}
        >
            <div
                onClick={onSelect}
                title={lesson.title}
                className={cn(
                    'mx-2 mb-1 flex cursor-pointer items-center gap-2 rounded-xl px-3 py-3 pr-14 transition-all',
                    isSelected
                        ? 'bg-brand-blue text-white shadow-lg shadow-brand-blue/20'
                        : 'text-brand-navy/70 hover:bg-brand-blue/10 hover:text-brand-blue',
                )}
            >
                <button
                    type="button"
                    {...attributes}
                    {...listeners}
                    onClick={(e) => e.stopPropagation()}
                    onPointerDown={(e) => {
                        e.stopPropagation();
                        listeners?.onPointerDown?.(e);
                    }}
                    title="Arrastra para reordenar la clase"
                    className={cn(
                        'shrink-0 cursor-grab rounded p-0.5 active:cursor-grabbing',
                        isSelected
                            ? 'text-white/70 hover:text-white'
                            : 'text-brand-navy/30 hover:text-brand-blue',
                    )}
                >
                    <GripVertical className="h-3.5 w-3.5 shrink-0" />
                </button>
                {lesson.image ? (
                    <img
                        src={resolveModuleImageUrl(lesson.image) || ''}
                        alt={lesson.title}
                        className="h-6 w-6 shrink-0 rounded-md object-cover"
                    />
                ) : (
                    <BookOpen
                        className={cn(
                            'h-4 w-4 shrink-0',
                            isSelected ? 'text-white' : 'text-brand-navy/30',
                        )}
                    />
                )}
                <span className="min-w-0 flex-1 break-words whitespace-normal text-xs leading-snug font-bold tracking-normal">
                    {formatLessonTitle(lesson.title)}
                </span>
            </div>
            <div className="absolute top-1/2 right-4 flex -translate-y-1/2 items-center gap-1 opacity-0 transition-opacity group-hover/lesson:opacity-100">
                <Button
                    variant="ghost"
                    size="icon"
                    title="Editar lección y portada"
                    className={cn(
                        'h-7 w-7 rounded-lg',
                        isSelected
                            ? 'text-white hover:bg-white/20'
                            : 'text-brand-blue hover:bg-brand-blue/10',
                    )}
                    onClick={(e) => {
                        e.stopPropagation();
                        onEdit();
                    }}
                >
                    <Pencil className="h-3 w-3" />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    className={cn(
                        'h-7 w-7 rounded-lg',
                        isSelected
                            ? 'text-white hover:bg-white/20'
                            : 'text-destructive hover:bg-destructive/10',
                    )}
                    onClick={(e) => {
                        e.stopPropagation();
                        onDelete();
                    }}
                >
                    <Trash2 className="h-3 w-3" />
                </Button>
            </div>
        </div>
    );
}

interface Course {
    id: number;
    title: string;
    modules: Module[];
}

interface Props {
    course: Course;
    routePrefix?: string;
}

function normalizeRoutePrefix(rawPrefix?: string): string {
    const fallback =
        typeof window !== 'undefined' &&
        window.location.pathname.startsWith('/instructor')
            ? '/instructor'
            : '/admin';
    const raw = (rawPrefix || fallback).trim();
    const withLeading = raw.startsWith('/') ? raw : `/${raw}`;

    return withLeading.replace(/\/+$/, '') || '/admin';
}

function timeLimitToMinutes(val: string | number | null | undefined): number {
    if (val === null || val === undefined || val === '') {
return 30;
}

    if (typeof val === 'number') {
return Number.isFinite(val) ? val : 30;
}

    const trimmed = String(val).trim();

    if (/^\d+$/.test(trimmed)) {
return parseInt(trimmed, 10);
}

    const parts = trimmed.split(':').map((p) => parseInt(p, 10));

    if (parts.length >= 2 && !parts.some((n) => Number.isNaN(n))) {
        return parts[0] * 60 + parts[1];
    }

    return 30;
}

function minutesToTimeString(minutes: number): string {
    const safeMins = Math.max(0, Math.floor(Number.isFinite(minutes) ? minutes : 0));
    const h = Math.floor(safeMins / 60);
    const m = safeMins % 60;

    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:00`;
}

const Toast = ({
    message,
    type,
    onClose,
}: {
    message: string;
    type: 'success' | 'error';
    onClose: () => void;
}) => {
    useEffect(() => {
        const timer = setTimeout(onClose, 5000);

        return () => clearTimeout(timer);
    }, [onClose]);

    return (
        <motion.div
            initial={{ opacity: 0, y: 50, scale: 0.9 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={{ opacity: 0, scale: 0.95 }}
            className={cn(
                'fixed right-8 bottom-8 z-[100] flex items-center gap-3 rounded-[2rem] border-2 px-6 py-4 shadow-2xl backdrop-blur-md',
                type === 'success'
                    ? 'border-emerald-200 bg-emerald-50/90 text-emerald-800'
                    : 'bg-coral-50/90 border-brand-coral/20 text-brand-coral',
            )}
        >
            {type === 'success' ? (
                <CheckCircle className="h-5 w-5" />
            ) : (
                <AlertCircle className="h-5 w-5" />
            )}
            <span className="text-[10px] font-black tracking-widest uppercase">
                {message}
            </span>
            <button onClick={onClose} className="ml-4 hover:opacity-50">
                <X className="h-4 w-4" />
            </button>
        </motion.div>
    );
};

const QUIZ_TYPES = [
    'EGEL',
    'EXANI',
    'ENARM',
];

const CHUNK_SIZE = 5 * 1024 * 1024; // 5MB
const MAX_PDF_BYTES = 150 * 1024 * 1024; // 150MB

// === Componente Principal: Builder ===

export default function Builder({ course, routePrefix }: Props) {
    const { props } = usePage();
    const flash = props.flash as { success?: string | null; error?: string | null } | undefined;
    const flashSuccess = flash?.success ?? null;
    const flashError = flash?.error ?? null;
    const prefix = normalizeRoutePrefix(routePrefix);

    const [selectedItem, setSelectedItem] = useState<{
        type: 'course' | 'module' | 'lesson';
        id: number | null;
    }>({ type: 'course', id: course.id });

    const [isModuleModalOpen, setIsModuleModalOpen] = useState(false);
    const [isEditModuleModalOpen, setIsEditModuleModalOpen] = useState(false);
    const [isEditLessonModalOpen, setIsEditLessonModalOpen] = useState(false);
    const [isLessonModalOpen, setIsLessonModalOpen] = useState(false);
    const [isQuestionModalOpen, setIsQuestionModalOpen] = useState(false);
    const [isImportModalOpen, setIsImportModalOpen] = useState(false);
    const [isMediaModalOpen, setIsMediaModalOpen] = useState(false);
    const [isPreviewModalOpen, setIsPreviewModalOpen] = useState(false);
    const [previewVideoUrl, setPreviewVideoUrl] = useState<string | null>(null);
    const [activeModuleId, setActiveModuleId] = useState<number | null>(null);
    const [editingModule, setEditingModule] = useState<Module | null>(null);
    const [editingLesson, setEditingLesson] = useState<Lesson | null>(null);
    const [isEditingLessonTitle, setIsEditingLessonTitle] = useState(false);
    const [toast, setToast] = useState<{
        message: string;
        type: 'success' | 'error';
    } | null>(null);

    // Chunk upload state
    const [chunkUploading, setChunkUploading] = useState(false);
    const [chunkProgress, setChunkProgress] = useState(0);
    const [chunkStatusText, setChunkStatusText] = useState('');
    const [chunkFileInfo, setChunkFileInfo] = useState<{ name: string; sizeMb: string } | null>(null);
    const chunkAbortRef = useRef<AbortController | null>(null);
    const [mediaFile, setMediaFile] = useState<File | null>(null);
    const [mediaImagePreview, setMediaImagePreview] = useState<string | null>(null);
    const [videoSourceMode, setVideoSourceMode] = useState<'file' | 'url'>('file');
    const [mediaSubmitting, setMediaSubmitting] = useState(false);

    // Optimistic modules order for instant Drag & Drop
    const [orderedModules, setOrderedModules] = useState<Module[]>(course.modules || []);

    useEffect(() => {
        setOrderedModules(course.modules || []);
    }, [course.modules]);

    const dndSensors = useSensors(
        useSensor(PointerSensor, {
            activationConstraint: {
                distance: 5,
            },
        }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    // Question Create/Edit State
    const [editingQuestion, setEditingQuestion] = useState<Question | null>(null);
    const [questionSaving, setQuestionSaving] = useState(false);
    const [questionImageFile, setQuestionImageFile] = useState<File | null>(null);
    const [questionImagePreview, setQuestionImagePreview] = useState<string | null>(null);
    const [answerImageFiles, setAnswerImageFiles] = useState<Record<number, File | null>>({});
    const [answerImagePreviews, setAnswerImagePreviews] = useState<Record<number, string | null>>({});
    const [questionFormState, setQuestionFormState] = useState<{
        slug: string;
        text: string;
        explanation: string;
        points: string;
        answers: Answer[];
    }>({
        slug: '',
        text: '',
        explanation: '',
        points: '1',
        answers: [
            { text: '', is_correct: true },
            { text: '', is_correct: false },
            { text: '', is_correct: false },
            { text: '', is_correct: false },
        ],
    });

    // Scheduling State
    const [isSchedulingModalOpen, setIsSchedulingModalOpen] = useState(false);
    const [schedulingTarget, setSchedulingTarget] = useState<any>(null);
    const [schedulingType, setSchedulingType] = useState<
        'Modulo' | 'Lección' | 'Examen'
    >('Modulo');

    // Forms
    const [newModuleState, setNewModuleState] = useState<{
        title: string;
        content: string;
        is_active: boolean;
        imageFile: File | null;
        imagePreview: string | null;
        processing: boolean;
    }>({
        title: '',
        content: '',
        is_active: true,
        imageFile: null,
        imagePreview: null,
        processing: false,
    });

    const [editModuleState, setEditModuleState] = useState<{
        title: string;
        content: string;
        is_active: boolean;
        imageFile: File | null;
        imagePreview: string | null;
        removeImage: boolean;
        processing: boolean;
    }>({
        title: '',
        content: '',
        is_active: true,
        imageFile: null,
        imagePreview: null,
        removeImage: false,
        processing: false,
    });

    const [editLessonState, setEditLessonState] = useState<{
        title: string;
        is_active: boolean;
        imageFile: File | null;
        imagePreview: string | null;
        removeImage: boolean;
        processing: boolean;
    }>({
        title: '',
        is_active: true,
        imageFile: null,
        imagePreview: null,
        removeImage: false,
        processing: false,
    });

    const lessonForm = useForm({ title: '' });
    const [deletingInFlight, setDeletingInFlight] = useState(false);

    // Deletion states
    const [confirmDelete, setConfirmDelete] = useState<{
        type: 'module' | 'lesson' | 'media' | 'question' | 'quiz' | 'clear_questions';
        id: number;
        title?: string;
        hasChildren?: boolean;
        counts?: {
            media: number;
            quizzes: number;
            homework: number;
            lessons: number;
        };
    } | null>(null);

    const [prevFlash, setPrevFlash] = useState<{
        success: string | null;
        error: string | null;
    }>({ success: null, error: null });

    if (flashSuccess !== prevFlash.success || flashError !== prevFlash.error) {
        setPrevFlash({ success: flashSuccess, error: flashError });

        if (flashSuccess) {
            setToast({ message: flashSuccess, type: 'success' });
        } else if (flashError) {
            setToast({ message: flashError, type: 'error' });
        }
    }

    const activeLesson = useMemo(() => {
        if (selectedItem.type !== 'lesson') {
            return null;
        }

        for (const m of orderedModules || []) {
            const lesson = m.lessons?.find((l) => l.id === selectedItem.id);

            if (lesson) {
                return lesson;
            }
        }

        return null;
    }, [selectedItem, orderedModules]);

    const activeModule = useMemo(() => {
        if (selectedItem.type !== 'module') {
            return null;
        }

        return orderedModules?.find((m) => m.id === selectedItem.id) ?? null;
    }, [selectedItem, orderedModules]);

    const isModuleSelected = selectedItem.type === 'module' && activeModule !== null;
    const activeNode = isModuleSelected ? activeModule : activeLesson;

    const contentForm = useForm({
        content: activeLesson?.content || '',
    });

    const lessonTitleForm = useForm({
        title: activeLesson?.title || '',
    });

    const quizForm = useForm({
        quiz_id: null as number | null,
        title: 'Evaluación de Lección',
        description: '',
        type: 'EGEL',
        time_limit: 30,
        attempts_allowed: 1,
        passing_score: 75,
        tiempo_caducidad: '20',
        tiempo_vigencia: '10',
        feedback_scope: 'incorrect_only' as string,
        prevent_backtrack: false as boolean,
        shuffle_questions: true as boolean,
        shuffle_answers: true as boolean,
    });

    const homeworkForm = useForm({
        title: '',
        description: '',
        has_points: false,
        points: 100,
    });

    const mediaForm = useForm({
        title: '',
        file_type: 'video',
        file_path: '',
        is_downloadable: false,
    });

    const importForm = useForm({
        file: null as File | null,
    });

    // === Handlers de Selección, Módulos y Lecciones ===

    const handleSelectLesson = (lesson: Lesson) => {
        setSelectedItem({ type: 'lesson', id: lesson.id });
        contentForm.setData('content', lesson.content || '');
        lessonTitleForm.setData('title', lesson.title || '');
        setIsEditingLessonTitle(false);

        const qz = lesson.quizzes?.[0];
        quizForm.setData({
            quiz_id: qz?.id ?? null,
            title: qz?.title ?? 'Evaluación de Lección',
            description: qz?.description ?? qz?.descripcion ?? '',
            type: qz?.type ?? 'EGEL',
            time_limit: timeLimitToMinutes(qz?.time_limit),
            attempts_allowed: Number(qz?.attempts_allowed ?? 1),
            passing_score: Number(qz?.passing_score ?? 75),
            tiempo_caducidad:
                qz?.tiempo_caducidad !== undefined && qz?.tiempo_caducidad !== null
                    ? String(qz.tiempo_caducidad)
                    : '20',
            tiempo_vigencia: qz?.tiempo_vigencia
                ? String(timeLimitToMinutes(qz.tiempo_vigencia))
                : '10',
            feedback_scope: qz?.feedback_scope || 'incorrect_only',
            prevent_backtrack: Boolean(qz?.prevent_backtrack ?? false),
            shuffle_questions:
                qz?.shuffle_questions !== undefined && qz?.shuffle_questions !== null
                    ? Boolean(qz.shuffle_questions)
                    : true,
            shuffle_answers:
                qz?.shuffle_answers !== undefined && qz?.shuffle_answers !== null
                    ? Boolean(qz.shuffle_answers)
                    : true,
        });

        const hw =
            lesson.homeworkAssignments?.[0] || lesson.homework_assignments?.[0];
        const resolvedPoints = Number(lesson.homework_points ?? hw?.points ?? 0);
        homeworkForm.setData({
            title: lesson.homework_title || hw?.title || `Tarea: "${lesson.title}"`,
            description: lesson.summary || hw?.description || '',
            has_points: resolvedPoints > 0,
            points: resolvedPoints > 0 ? resolvedPoints : 100,
        });
    };

    const handleSelectModule = (module: Module) => {
        setSelectedItem({ type: 'module', id: module.id });
        contentForm.setData('content', module.content || '');
        lessonTitleForm.setData('title', module.title || '');
        setIsEditingLessonTitle(false);

        const qz = module.quizzes?.[0];
        quizForm.setData({
            quiz_id: qz?.id ?? null,
            title: qz?.title ?? 'Evaluación de Módulo',
            description: qz?.description ?? qz?.descripcion ?? '',
            type: qz?.type ?? 'EGEL',
            time_limit: timeLimitToMinutes(qz?.time_limit),
            attempts_allowed: Number(qz?.attempts_allowed ?? 1),
            passing_score: Number(qz?.passing_score ?? 75),
            tiempo_caducidad:
                qz?.tiempo_caducidad !== undefined && qz?.tiempo_caducidad !== null
                    ? String(qz.tiempo_caducidad)
                    : '20',
            tiempo_vigencia: qz?.tiempo_vigencia
                ? String(timeLimitToMinutes(qz.tiempo_vigencia))
                : '10',
            feedback_scope: qz?.feedback_scope || 'incorrect_only',
            prevent_backtrack: Boolean(qz?.prevent_backtrack ?? false),
            shuffle_questions:
                qz?.shuffle_questions !== undefined && qz?.shuffle_questions !== null
                    ? Boolean(qz.shuffle_questions)
                    : true,
            shuffle_answers:
                qz?.shuffle_answers !== undefined && qz?.shuffle_answers !== null
                    ? Boolean(qz.shuffle_answers)
                    : true,
        });
    };

    const handleAddModule = (e: React.FormEvent) => {
        e.preventDefault();

        const formData = new FormData();
        formData.append('title', newModuleState.title);
        formData.append('content', normalizeOptionalRichHtml(newModuleState.content));
        formData.append('is_active', newModuleState.is_active ? '1' : '0');

        if (newModuleState.imageFile) {
            formData.append('image', newModuleState.imageFile);
        }

        setNewModuleState((prev) => ({ ...prev, processing: true }));

        router.post(`${prefix}/courses/${course.id}/modules`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setIsModuleModalOpen(false);
                setNewModuleState({
                    title: '',
                    content: '',
                    is_active: true,
                    imageFile: null,
                    imagePreview: null,
                    processing: false,
                });
            },
            onFinish: () => {
                setNewModuleState((prev) => ({ ...prev, processing: false }));
            },
        });
    };

    const handleEditModule = (module: Module) => {
        setEditingModule(module);
        setEditModuleState({
            title: module.title,
            content: module.content || '',
            is_active: Boolean(module.is_active ?? true),
            imageFile: null,
            imagePreview: resolveModuleImageUrl(module.image),
            removeImage: false,
            processing: false,
        });
        setIsEditModuleModalOpen(true);
    };

    const handleUpdateModule = (e: React.FormEvent) => {
        e.preventDefault();

        if (!editingModule) {
            return;
        }

        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('title', editModuleState.title);
        formData.append('content', normalizeOptionalRichHtml(editModuleState.content));
        formData.append('is_active', editModuleState.is_active ? '1' : '0');
        formData.append('remove_image', editModuleState.removeImage ? '1' : '0');

        if (editModuleState.imageFile) {
            formData.append('image', editModuleState.imageFile);
        }

        setEditModuleState((prev) => ({ ...prev, processing: true }));

        router.post(`${prefix}/modules/${editingModule.id}`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setIsEditModuleModalOpen(false);
                setEditingModule(null);
            },
            onFinish: () => {
                setEditModuleState((prev) => ({ ...prev, processing: false }));
            },
        });
    };

    const handleMoveModule = (index: number, direction: 'up' | 'down') => {
        const modules = [...orderedModules];
        const targetIndex = direction === 'up' ? index - 1 : index + 1;

        if (targetIndex < 0 || targetIndex >= modules.length) {
            return;
        }

        const [moved] = modules.splice(index, 1);
        modules.splice(targetIndex, 0, moved);
        setOrderedModules(modules);

        router.post(
            `${prefix}/courses/${course.id}/modules/reorder`,
            {
                modules: modules.map((m, idx) => ({
                    id: m.id,
                    position: idx + 1,
                })),
            },
            { preserveScroll: true },
        );
    };

    const handleDragEndModules = (event: DragEndEvent) => {
        const { active, over } = event;
        if (!over || active.id === over.id) {
            return;
        }

        const oldIndex = orderedModules.findIndex((m) => m.id === active.id);
        const newIndex = orderedModules.findIndex((m) => m.id === over.id);
        if (oldIndex === -1 || newIndex === -1) {
            return;
        }

        const reordered = arrayMove(orderedModules, oldIndex, newIndex);
        setOrderedModules(reordered);

        router.post(
            `${prefix}/courses/${course.id}/modules/reorder`,
            {
                modules: reordered.map((m, idx) => ({
                    id: m.id,
                    position: idx + 1,
                })),
            },
            { preserveScroll: true },
        );
    };

    const handleDragEndLessons = (moduleId: number, event: DragEndEvent) => {
        const { active, over } = event;
        if (!over || active.id === over.id) {
            return;
        }

        const targetModule = orderedModules.find((m) => m.id === moduleId);
        if (!targetModule) {
            return;
        }

        const lessons = targetModule.lessons || [];
        const oldIndex = lessons.findIndex((l) => l.id === active.id);
        const newIndex = lessons.findIndex((l) => l.id === over.id);
        if (oldIndex === -1 || newIndex === -1) {
            return;
        }

        const reorderedLessons = arrayMove(lessons, oldIndex, newIndex);
        setOrderedModules((prev) =>
            prev.map((m) =>
                m.id === moduleId ? { ...m, lessons: reorderedLessons } : m,
            ),
        );

        router.post(
            `${prefix}/modules/${moduleId}/lessons/reorder`,
            {
                lessons: reorderedLessons.map((l, idx) => ({
                    id: l.id,
                    position: idx + 1,
                })),
            },
            { preserveScroll: true },
        );
    };

    const handleDeleteModule = () => {
        if (!confirmDelete) {
return;
}

        router.delete(`${prefix}/modules/${confirmDelete.id}`, {
            onSuccess: () => setConfirmDelete(null),
            onError: (err: Record<string, string>) => {
                if (err.error) {
setToast({ message: err.error, type: 'error' });
}
            },
            preserveScroll: true,
        });
    };

    const handleAddLesson = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeModuleId) {
return;
}

        lessonForm.post(`${prefix}/modules/${activeModuleId}/lessons`, {
            onSuccess: () => {
                setIsLessonModalOpen(false);
                lessonForm.reset();
            },
        });
    };

    const handleUpdateLessonTitle = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeNode) {
return;
}

        const url = isModuleSelected
            ? `${prefix}/modules/${activeNode.id}`
            : `${prefix}/lessons/${activeNode.id}`;

        lessonTitleForm.patch(url, {
            onSuccess: () => setIsEditingLessonTitle(false),
            preserveScroll: true,
        });
    };

    const handleDeleteLesson = () => {
        if (!confirmDelete) {
return;
}

        router.delete(`${prefix}/lessons/${confirmDelete.id}`, {
            onSuccess: () => {
                setConfirmDelete(null);
                setSelectedItem({ type: 'course', id: course.id });
            },
            onError: (err: Record<string, string>) => {
                if (err.error) {
setToast({ message: err.error, type: 'error' });
}
            },
            preserveScroll: true,
        });
    };

    const handleSaveContent = () => {
        if (!activeNode) {
return;
}

        contentForm.patch(`${prefix}/lessons/${activeNode.id}`, {
            preserveScroll: true,
        });
    };

    // === Subida por Chunks y Multimedia ===

    const handleEditLesson = (lesson: Lesson) => {
        setEditingLesson(lesson);
        setEditLessonState({
            title: lesson.title,
            is_active: Boolean(lesson.is_active ?? true),
            imageFile: null,
            imagePreview: resolveModuleImageUrl(lesson.image),
            removeImage: false,
            processing: false,
        });
        setIsEditLessonModalOpen(true);
    };

    const handleUpdateLesson = (e: React.FormEvent) => {
        e.preventDefault();

        if (!editingLesson) {
            return;
        }

        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('title', editLessonState.title);
        formData.append('is_active', editLessonState.is_active ? '1' : '0');
        formData.append('remove_image', editLessonState.removeImage ? '1' : '0');

        if (editLessonState.imageFile) {
            formData.append('image', editLessonState.imageFile);
        }

        setEditLessonState((prev) => ({ ...prev, processing: true }));

        router.post(`${prefix}/lessons/${editingLesson.id}`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setIsEditLessonModalOpen(false);
                setEditingLesson(null);
            },
            onFinish: () => {
                setEditLessonState((prev) => ({ ...prev, processing: false }));
            },
        });
    };

    const handleChunkVideoUpload = async (file: File) => {
        if (!file.name.toLowerCase().endsWith('.mp4')) {
            setToast({
                message: 'Solo se permiten archivos de video MP4 para subida fragmentada.',
                type: 'error',
            });

            return;
        }

        const abortController = new AbortController();
        chunkAbortRef.current = abortController;
        setChunkUploading(true);
        setChunkProgress(0);
        setChunkFileInfo({
            name: file.name,
            sizeMb: (file.size / (1024 * 1024)).toFixed(1),
        });

        const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
        const identifier = `vid_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;

        try {
            for (let index = 0; index < totalChunks; index++) {
                if (abortController.signal.aborted) {
                    return;
                }

                setChunkStatusText(`Preparando fragmento ${index + 1} de ${totalChunks}...`);
                const start = index * CHUNK_SIZE;
                const end = Math.min(file.size, start + CHUNK_SIZE);
                const rawChunk = file.slice(start, end);
                const buffer = await rawChunk.arrayBuffer();
                const memoryBlob = new Blob([buffer], { type: 'video/mp4' });

                let completedResponse: { completed?: boolean; filename?: string } | null = null;
                let lastErr: unknown = null;

                for (let attempt = 0; attempt < 4; attempt++) {
                    if (abortController.signal.aborted) {
                        return;
                    }

                    setChunkStatusText(
                        attempt === 0
                            ? `Subiendo fragmento ${index + 1} de ${totalChunks}...`
                            : `Reintentando fragmento ${index + 1} de ${totalChunks} (intento ${attempt + 1}/4)...`,
                    );

                    const formData = new FormData();
                    formData.append('file', memoryBlob, file.name);
                    formData.append('index', String(index));
                    formData.append('total_chunks', String(totalChunks));
                    formData.append('identifier', identifier);
                    formData.append('filename', file.name);
                    formData.append('course_id', String(course.id));
                    if (activeNode?.id) {
                        formData.append('lesson_id', String(activeNode.id));
                    }

                    try {
                        const response = await axios.post(`${prefix}/media/upload-chunk`, formData, {
                            headers: { 'Content-Type': 'multipart/form-data' },
                            timeout: index === totalChunks - 1 ? 300000 : 90000,
                            signal: abortController.signal,
                        });
                        completedResponse = response.data;
                        lastErr = null;
                        break;
                    } catch (err: unknown) {
                        lastErr = err;
                        if (abortController.signal.aborted) {
                            return;
                        }
                        const status = (err as { response?: { status?: number } })?.response?.status;
                        if (status && status >= 400 && status < 500 && status !== 408 && status !== 429) {
                            throw err;
                        }
                        await new Promise((resolve) => setTimeout(resolve, 1500 * Math.pow(2, attempt)));
                    }
                }

                if (lastErr) {
                    throw lastErr;
                }

                const pct = Math.round(((index + 1) / totalChunks) * 100);
                setChunkProgress(pct);

                if (completedResponse?.completed && completedResponse?.filename) {
                    mediaForm.setData((prev) => ({
                        ...prev,
                        file_type: 'video',
                        file_path: completedResponse!.filename!,
                        title: prev.title || file.name.replace(/\.mp4$/i, ''),
                    }));
                    setChunkStatusText(`Listo: ${completedResponse.filename}`);
                    setToast({
                        message: 'Video MP4 subido correctamente por fragmentos.',
                        type: 'success',
                    });
                }
            }
        } catch (err: unknown) {
            if (abortController.signal.aborted) {
                setChunkStatusText('Carga cancelada.');
                return;
            }
            const axiosErr = err as {
                response?: { data?: { error?: string; message?: string; errors?: Record<string, string[]> } };
            };
            const firstValidation = axiosErr?.response?.data?.errors
                ? Object.values(axiosErr.response.data.errors).flat()[0]
                : null;
            setToast({
                message:
                    firstValidation ||
                    axiosErr?.response?.data?.error ||
                    axiosErr?.response?.data?.message ||
                    'Error al subir el video por fragmentos. Intenta de nuevo.',
                type: 'error',
            });
            setChunkStatusText('Error al subir el video.');
        } finally {
            setChunkUploading(false);
            chunkAbortRef.current = null;
        }
    };

    const handleCancelChunkUpload = () => {
        if (chunkAbortRef.current) {
            chunkAbortRef.current.abort();
        }
        setChunkUploading(false);
        setChunkProgress(0);
        setChunkStatusText('');
        setChunkFileInfo(null);
    };

    const resetMediaModalState = () => {
        handleCancelChunkUpload();
        mediaForm.reset();
        setMediaFile(null);
        setMediaImagePreview(null);
        setVideoSourceMode('file');
    };

    const handleAddMedia = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeNode) {
            return;
        }

        const type = mediaForm.data.file_type;

        if (type === 'image' || type === 'document') {
            if (!mediaFile) {
                setToast({
                    message:
                        type === 'image'
                            ? 'Selecciona una imagen para subir.'
                            : 'Selecciona un archivo PDF para subir.',
                    type: 'error',
                });

                return;
            }

            const formData = new FormData();
            formData.append('file_type', type);
            formData.append('file', mediaFile);
            formData.append(
                'is_downloadable',
                mediaForm.data.is_downloadable ? '1' : '0',
            );

            setMediaSubmitting(true);
            router.post(`${prefix}/lessons/${activeNode.id}/media`, formData, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setIsMediaModalOpen(false);
                    resetMediaModalState();
                },
                onError: (errors: Record<string, string>) => {
                    const firstErr = Object.values(errors)[0];
                    if (firstErr) {
                        setToast({ message: firstErr, type: 'error' });
                    }
                },
                onFinish: () => setMediaSubmitting(false),
            });

            return;
        }

        mediaForm.post(`${prefix}/lessons/${activeNode.id}/media`, {
            onSuccess: () => {
                setIsMediaModalOpen(false);
                resetMediaModalState();
            },
            preserveScroll: true,
        });
    };

    const handleDeleteMedia = (id: number) => {
        router.delete(`${prefix}/media/${id}`, { preserveScroll: true });
    };

    // === Evaluaciones, Reactivos e Importación ===

    const handleSaveQuiz = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeNode) {
            return;
        }

        quizForm.transform((data) => ({
            ...data,
            quiz_id: activeQuiz?.id ?? data.quiz_id,
        }));
        quizForm.post(`${prefix}/lessons/${activeNode.id}/quiz`, {
            preserveScroll: true,
        });
    };

    const openNewQuestionModal = () => {
        setEditingQuestion(null);
        setQuestionImageFile(null);
        setQuestionImagePreview(null);
        setAnswerImageFiles({});
        setAnswerImagePreviews({});
        setQuestionFormState({
            slug: '',
            text: '',
            explanation: '',
            points: '1',
            answers: [
                { text: '', is_correct: true },
                { text: '', is_correct: false },
                { text: '', is_correct: false },
                { text: '', is_correct: false },
            ],
        });
        setIsQuestionModalOpen(true);
    };

    const openEditQuestionModal = (question: Question) => {
        setEditingQuestion(question);
        setQuestionImageFile(null);
        setAnswerImageFiles({});
        const existingImg = question.image || question.imagen || null;
        setQuestionImagePreview(
            existingImg
                ? existingImg.startsWith('http')
                    ? existingImg
                    : `${prefix}/preguntas/imagen/${existingImg}`
                : null,
        );

        const normalizedAnswers: Answer[] =
            question.answers && question.answers.length >= 2
                ? question.answers.map((a) => ({
                      id: a.id,
                      text: a.text,
                      is_correct: Boolean(a.is_correct),
                      image: a.image ?? null,
                      imagen: a.imagen ?? null,
                  }))
                : [
                      { text: '', is_correct: true },
                      { text: '', is_correct: false },
                      { text: '', is_correct: false },
                      { text: '', is_correct: false },
                  ];

        const initialAnswerPreviews: Record<number, string | null> = {};
        normalizedAnswers.forEach((a, idx) => {
            const existingAnsImg = a.image || a.imagen || null;

            if (existingAnsImg) {
                initialAnswerPreviews[idx] = existingAnsImg.startsWith('http')
                    ? existingAnsImg
                    : `${prefix}/preguntas/imagen/${existingAnsImg}`;
            }
        });
        setAnswerImagePreviews(initialAnswerPreviews);

        setQuestionFormState({
            slug: question.slug || '',
            text: question.text || '',
            explanation: question.explanation || '',
            points: String(question.points ?? 1),
            answers: normalizedAnswers,
        });
        setIsQuestionModalOpen(true);
    };

    const handleSaveQuestion = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeNode || (activeNode.quizzes?.length ?? 0) === 0) {
            return;
        }

        if (isEmptyRichHtml(questionFormState.text)) {
            setToast({
                message: 'El texto de la pregunta es obligatorio.',
                type: 'error',
            });

            return;
        }

        for (let idx = 0; idx < questionFormState.answers.length; idx++) {
            const ans = questionFormState.answers[idx];
            const hasAnsImg = Boolean(
                answerImageFiles[idx] || ans.image || ans.imagen,
            );

            if (isEmptyRichHtml(ans.text) && !hasAnsImg) {
                setToast({
                    message: `La opción ${String.fromCharCode(65 + idx)} debe tener texto o imagen.`,
                    type: 'error',
                });

                return;
            }
        }

        const parsedPoints = parseFloat(questionFormState.points);
        const safePoints = Number.isNaN(parsedPoints) ? 0 : parsedPoints;
        const normalizedExplanation = normalizeOptionalRichHtml(
            questionFormState.explanation,
        );

        setQuestionSaving(true);

        const targetUrl = editingQuestion
            ? `${prefix}/questions/${editingQuestion.id}`
            : `${prefix}/quizzes/${activeNode.quizzes![0].id}/questions`;

        const hasAnyImageFile =
            Boolean(questionImageFile) ||
            Object.values(answerImageFiles).some(Boolean);

        if (hasAnyImageFile) {
            const formData = new FormData();

            if (editingQuestion) {
                formData.append('_method', 'PATCH');
            }

            formData.append('slug', questionFormState.slug);
            formData.append('text', questionFormState.text);
            formData.append('explanation', normalizedExplanation);
            formData.append('points', String(safePoints));

            if (questionImageFile) {
                formData.append('image', questionImageFile);
            }

            questionFormState.answers.forEach((ans, idx) => {
                if (ans.id) {
                    formData.append(`answers[${idx}][id]`, String(ans.id));
                }

                const resolvedText = isEmptyRichHtml(ans.text)
                    ? '<p></p>'
                    : ans.text;
                formData.append(`answers[${idx}][text]`, resolvedText);
                formData.append(
                    `answers[${idx}][is_correct]`,
                    ans.is_correct ? '1' : '0',
                );

                const ansFile = answerImageFiles[idx];

                if (ansFile) {
                    formData.append(`answers[${idx}][image]`, ansFile);
                }
            });

            router.post(targetUrl, formData, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setIsQuestionModalOpen(false);
                    setEditingQuestion(null);
                    setQuestionImageFile(null);
                    setQuestionImagePreview(null);
                    setAnswerImageFiles({});
                    setAnswerImagePreviews({});
                },
                onError: () => {
                    setToast({
                        message: 'Revisa los campos de la pregunta.',
                        type: 'error',
                    });
                },
                onFinish: () => setQuestionSaving(false),
            });

            return;
        }

        const payload = {
            slug: questionFormState.slug || null,
            text: questionFormState.text,
            explanation: normalizedExplanation || null,
            points: safePoints,
            answers: questionFormState.answers.map((ans) => ({
                ...(ans.id ? { id: ans.id } : {}),
                text: isEmptyRichHtml(ans.text) ? '<p></p>' : ans.text,
                is_correct: Boolean(ans.is_correct),
            })),
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setIsQuestionModalOpen(false);
                setEditingQuestion(null);
                setAnswerImageFiles({});
                setAnswerImagePreviews({});
            },
            onError: () => {
                setToast({
                    message: 'Revisa los campos de la pregunta.',
                    type: 'error',
                });
            },
            onFinish: () => setQuestionSaving(false),
        };

        if (editingQuestion) {
            router.patch(targetUrl, payload, options);
        } else {
            router.post(targetUrl, payload, options);
        }
    };

    const handleImportSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeNode || (activeNode.quizzes?.length ?? 0) === 0) {
return;
}

        importForm.post(`${prefix}/quizzes/${activeNode.quizzes![0].id}/import-questions`, {
            onSuccess: () => {
                setIsImportModalOpen(false);
                importForm.reset();
            },
        });
    };

    const handleDeleteQuestion = (question: Question) => {
        setConfirmDelete({
            type: 'question',
            id: question.id,
            title: `Pregunta #${question.id}`,
            hasChildren: false,
        });
    };

    const handleExecuteConfirmDelete = () => {
        if (!confirmDelete || deletingInFlight) {
            return;
        }

        setDeletingInFlight(true);
        const target = confirmDelete;
        const urlMap: Record<typeof target.type, string> = {
            module: `${prefix}/modules/${target.id}`,
            lesson: `${prefix}/lessons/${target.id}`,
            media: `${prefix}/media/${target.id}`,
            question: `${prefix}/questions/${target.id}`,
            quiz: `${prefix}/quizzes/${target.id}`,
            clear_questions: `${prefix}/quizzes/${target.id}/questions`,
        };

        router.delete(urlMap[target.type], {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmDelete(null);
                if (target.type === 'lesson') {
                    setSelectedItem({ type: 'course', id: course.id });
                }
            },
            onError: (err: Record<string, string>) => {
                if (err.error) {
                    setToast({ message: err.error, type: 'error' });
                }
            },
            onFinish: () => setDeletingInFlight(false),
        });
    };

    // === Tareas y Programación de Contenido ===

    const handleSaveHomework = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeLesson) {
            return;
        }

        homeworkForm.transform((data) => ({
            ...data,
            points: data.has_points ? data.points : 0,
        }));
        homeworkForm.post(`${prefix}/lessons/${activeLesson.id}/homework`, {
            preserveScroll: true,
        });
    };

    const handleOpenScheduling = (
        type: 'Modulo' | 'Lección' | 'Examen',
        target: any,
    ) => {
        setSchedulingType(type);
        setSchedulingTarget(target);
        setIsSchedulingModalOpen(true);
    };

    const handleSaveScheduling = (formValues: any) => {
        if (!schedulingTarget) {
return;
}

        if (schedulingType === 'Examen') {
            if (!activeNode) {
return;
}

            router.post(
                `${prefix}/lessons/${activeNode.id}/quiz`,
                {
                    ...quizForm.data,
                    quiz_id: activeQuiz?.id ?? quizForm.data.quiz_id,
                    ...formValues,
                },
                {
                    onSuccess: () => {
                        setIsSchedulingModalOpen(false);
                        setToast({
                            message: `${schedulingType} programado correctamente`,
                            type: 'success',
                        });
                    },
                    preserveScroll: true,
                },
            );

            return;
        }

        const url =
            schedulingType === 'Modulo'
                ? `${prefix}/modules/${schedulingTarget.id}`
                : `${prefix}/lessons/${schedulingTarget.id}`;

        router.patch(url, formValues, {
            onSuccess: () => {
                setIsSchedulingModalOpen(false);
                setToast({
                    message: `${schedulingType} programado correctamente`,
                    type: 'success',
                });
            },
            preserveScroll: true,
        });
    };

    const activeQuiz = activeNode?.quizzes?.[0];

    // === Renderizado Principal y Modales ===

    return (
        <>
            <Head title={`Constructor - ${course.title}`} />

            <AnimatePresence>
                {toast && (
                    <Toast
                        message={toast.message}
                        type={toast.type}
                        onClose={() => setToast(null)}
                    />
                )}
            </AnimatePresence>

            <div className="flex h-[calc(100vh-4rem)] flex-col bg-[#F8FAFC]">
                <header className="flex items-center justify-between border-b bg-white p-4 shadow-sm">
                    <div className="flex items-center gap-4">
                        <Button
                            variant="ghost"
                            size="icon"
                            asChild
                            className="rounded-xl border hover:bg-gray-50"
                        >
                            <Link href={`${prefix}/cursos`}>
                                <ArrowLeft className="h-5 w-5" />
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-xl font-black tracking-tight text-brand-navy uppercase">
                                {course.title}
                            </h1>
                            <div className="flex items-center gap-2 text-[10px] font-black tracking-widest text-muted-foreground uppercase">
                                <span>Constructor</span>{' '}
                                <ChevronRight className="h-3 w-3" />
                                <span className="text-brand-blue">Suite Pedagógica</span>
                            </div>
                        </div>
                    </div>
                </header>

                <div className="flex flex-1 overflow-hidden">
                    <aside className="flex w-80 shrink-0 flex-col overflow-y-auto border-r bg-white lg:w-[22rem] xl:w-96">
                        <div className="flex items-center justify-between border-b bg-gray-50/50 p-4">
                            <span className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                Estructura del Curso
                            </span>
                            <Dialog
                                open={isModuleModalOpen}
                                onOpenChange={setIsModuleModalOpen}
                            >
                                <DialogTrigger asChild>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        className="h-8 w-8 rounded-full text-brand-blue hover:bg-brand-blue/10"
                                    >
                                        <Plus className="h-5 w-5" />
                                    </Button>
                                </DialogTrigger>
                                <DialogContent className="max-h-[90vh] overflow-y-auto rounded-[2rem] border-2 shadow-2xl sm:max-w-2xl">
                                    <DialogHeader>
                                        <DialogTitle className="font-black tracking-tight uppercase">
                                            Nuevo Módulo
                                        </DialogTitle>
                                    </DialogHeader>
                                    <form
                                        onSubmit={handleAddModule}
                                        className="space-y-5 py-4"
                                    >
                                        <div className="grid gap-2">
                                            <Label className="font-bold">
                                                Título del Módulo *
                                            </Label>
                                            <Input
                                                required
                                                value={newModuleState.title}
                                                onChange={(e) =>
                                                    setNewModuleState((prev) => ({
                                                        ...prev,
                                                        title: e.target.value,
                                                    }))
                                                }
                                                placeholder="Ej: Introducción a la Anatomía"
                                                className="h-12 rounded-xl border-2"
                                            />
                                        </div>

                                        <div className="flex items-center justify-between rounded-2xl border-2 border-brand-navy/5 bg-gray-50/70 px-4 py-3">
                                            <div>
                                                <Label className="font-bold text-brand-navy">
                                                    Módulo Activo
                                                </Label>
                                                <p className="text-xs text-muted-foreground">
                                                    Si está desactivado, los alumnos no podrán verlo.
                                                </p>
                                            </div>
                                            <Switch
                                                checked={newModuleState.is_active}
                                                onCheckedChange={(val) =>
                                                    setNewModuleState((prev) => ({
                                                        ...prev,
                                                        is_active: val,
                                                    }))
                                                }
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label className="font-bold">
                                                Imagen del Módulo (Opcional)
                                            </Label>
                                            <div className="flex flex-col gap-3 rounded-2xl border-2 border-dashed border-brand-blue/25 bg-brand-blue/5 p-4">
                                                <label className="flex cursor-pointer items-center gap-3 text-xs font-bold text-brand-navy">
                                                    <UploadCloud className="h-5 w-5 text-brand-blue" />
                                                    <span>
                                                        {newModuleState.imageFile
                                                            ? newModuleState.imageFile.name
                                                            : 'Seleccionar imagen (JPG, PNG, WEBP)'}
                                                    </span>
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/png,image/webp"
                                                        className="hidden"
                                                        onChange={(e) => {
                                                            const file = e.target.files?.[0] || null;
                                                            setNewModuleState((prev) => ({
                                                                ...prev,
                                                                imageFile: file,
                                                                imagePreview: file
                                                                    ? URL.createObjectURL(file)
                                                                    : null,
                                                            }));
                                                        }}
                                                    />
                                                </label>
                                                {newModuleState.imagePreview && (
                                                    <div className="flex items-center gap-4">
                                                        <img
                                                            src={newModuleState.imagePreview}
                                                            alt="Vista previa del módulo"
                                                            className="h-20 w-20 rounded-xl border object-cover"
                                                        />
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setNewModuleState((prev) => ({
                                                                    ...prev,
                                                                    imageFile: null,
                                                                    imagePreview: null,
                                                                }))
                                                            }
                                                            className="text-xs text-destructive"
                                                        >
                                                            <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                                            Quitar imagen
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>
                                        </div>

                                        <div className="grid gap-2">
                                            <Label className="font-bold">
                                                Descripción / Contenido del Módulo
                                            </Label>
                                            <RichTextEditor
                                                variant="standard"
                                                minHeightClassName="min-h-[180px]"
                                                content={newModuleState.content}
                                                onChange={(val) =>
                                                    setNewModuleState((prev) => ({
                                                        ...prev,
                                                        content: val,
                                                    }))
                                                }
                                                imageUploadUrl={`${prefix}/editor/upload-image`}
                                                imageUploadExtraData={{ course_id: course.id }}
                                                placeholder="Describe los objetivos o contenido introductorio del módulo..."
                                            />
                                        </div>

                                        <DialogFooter>
                                            <Button
                                                type="submit"
                                                disabled={newModuleState.processing}
                                                className="h-12 rounded-xl bg-brand-blue px-8 font-bold tracking-widest uppercase shadow-lg shadow-brand-blue/20"
                                            >
                                                {newModuleState.processing
                                                    ? 'Creando...'
                                                    : 'Crear Módulo'}
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        </div>
                        <div className="p-3">
                            {orderedModules.length === 0 ? (
                                <div className="p-8 text-center text-xs text-muted-foreground italic">
                                    No hay módulos añadidos.
                                </div>
                            ) : (
                                <DndContext
                                    sensors={dndSensors}
                                    collisionDetection={closestCenter}
                                    onDragEnd={handleDragEndModules}
                                >
                                    <SortableContext
                                        items={orderedModules.map((m) => m.id)}
                                        strategy={verticalListSortingStrategy}
                                    >
                                        <Accordion type="multiple" className="space-y-2">
                                            {orderedModules.map((module, moduleIndex) => (
                                                <SortableBuilderModuleItem
                                                    key={module.id}
                                                    moduleId={module.id}
                                                    className={cn(
                                                        'overflow-hidden rounded-2xl border-2 bg-white shadow-sm transition-shadow hover:shadow-md',
                                                        selectedItem.type === 'module' &&
                                                            selectedItem.id === module.id
                                                            ? 'border-brand-blue/40 ring-2 ring-brand-blue/20'
                                                            : 'border-brand-navy/5',
                                                        !module.is_active && 'opacity-65',
                                                    )}
                                                >
                                                    {({ attributes, listeners }) => (
                                                        <>
                                                            <div className="group/module flex w-full flex-col">
                                                                <div className="flex w-full items-center pr-2">
                                                                    <button
                                                                        type="button"
                                                                        {...attributes}
                                                                        {...listeners}
                                                                        onClick={(e) => e.stopPropagation()}
                                                                        onPointerDown={(e) => {
                                                                            e.stopPropagation();
                                                                            listeners?.onPointerDown?.(e);
                                                                        }}
                                                                        title="Arrastra para reordenar el módulo"
                                                                        className="ml-2 shrink-0 cursor-grab rounded p-1 text-brand-navy/30 hover:bg-gray-100 hover:text-brand-blue active:cursor-grabbing"
                                                                    >
                                                                        <GripVertical className="h-4 w-4" />
                                                                    </button>
                                                                    <AccordionTrigger className="min-w-0 flex-1 px-2 py-3.5 hover:bg-gray-50/50 hover:no-underline">
                                                                        <div
                                                                            className="flex min-w-0 flex-1 items-center gap-3 text-left"
                                                                            onClick={(e) => {
                                                                                e.stopPropagation();
                                                                                handleSelectModule(module);
                                                                            }}
                                                                        >
                                                                            {module.image ? (
                                                                                <img
                                                                                    src={
                                                                                        resolveModuleImageUrl(
                                                                                            module.image,
                                                                                        ) || ''
                                                                                    }
                                                                                    alt={module.title}
                                                                                    className="h-7 w-7 shrink-0 rounded-md object-cover"
                                                                                />
                                                                            ) : (
                                                                                <Layout className="h-4 w-4 shrink-0 text-brand-navy/40" />
                                                                            )}
                                                                            <div className="min-w-0 flex-1">
                                                                                <span className="block break-words whitespace-normal text-xs leading-snug font-black tracking-normal text-brand-navy">
                                                                                    {formatLessonTitle(module.title)}
                                                                                </span>
                                                                                {!module.is_active && (
                                                                                    <Badge
                                                                                        variant="outline"
                                                                                        className="mt-1 border-amber-300 bg-amber-50 px-1.5 py-0 text-[9px] font-bold text-amber-700"
                                                                                    >
                                                                                        Inactivo
                                                                                    </Badge>
                                                                                )}
                                                                            </div>
                                                                        </div>
                                                                    </AccordionTrigger>
                                                                </div>
                                                                <div
                                                                    className={cn(
                                                                        'items-center justify-end gap-1 border-t border-brand-navy/5 bg-slate-50/70 px-3 py-1.5',
                                                                        selectedItem.type === 'module' &&
                                                                            selectedItem.id === module.id
                                                                            ? 'flex'
                                                                            : 'hidden group-hover/module:flex',
                                                                    )}
                                                                >
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        disabled={moduleIndex === 0}
                                                                        title="Subir módulo"
                                                                        className="h-7 w-7 text-gray-400 hover:bg-gray-100 hover:text-brand-navy disabled:opacity-30"
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            handleMoveModule(moduleIndex, 'up');
                                                                        }}
                                                                    >
                                                                        <ChevronUp className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        disabled={
                                                                            moduleIndex ===
                                                                            orderedModules.length - 1
                                                                        }
                                                                        title="Bajar módulo"
                                                                        className="h-7 w-7 text-gray-400 hover:bg-gray-100 hover:text-brand-navy disabled:opacity-30"
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            handleMoveModule(moduleIndex, 'down');
                                                                        }}
                                                                    >
                                                                        <ChevronDown className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="h-7 w-7 text-brand-blue hover:bg-brand-blue/10"
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            handleEditModule(module);
                                                                        }}
                                                                    >
                                                                        <Pencil className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="h-7 w-7 text-destructive hover:bg-destructive/10"
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            const lCount =
                                                                                module.lessons?.length || 0;
                                                                            const mCount =
                                                                                module.media?.length || 0;
                                                                            const qCount =
                                                                                module.quizzes?.length || 0;
                                                                            setConfirmDelete({
                                                                                type: 'module',
                                                                                id: module.id,
                                                                                title: module.title,
                                                                                hasChildren:
                                                                                    lCount + mCount + qCount > 0,
                                                                                counts: {
                                                                                    media: mCount,
                                                                                    quizzes: qCount,
                                                                                    homework: 0,
                                                                                    lessons: lCount,
                                                                                },
                                                                            });
                                                                        }}
                                                                    >
                                                                        <Trash2 className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </div>
                                                            </div>
                                                            <AccordionContent className="border-t-2 border-brand-navy/5 bg-gray-50/30 p-0">
                                                                <div className="py-2">
                                                                    <DndContext
                                                                        sensors={dndSensors}
                                                                        collisionDetection={closestCenter}
                                                                        onDragEnd={(event) =>
                                                                            handleDragEndLessons(
                                                                                module.id,
                                                                                event,
                                                                            )
                                                                        }
                                                                    >
                                                                        <SortableContext
                                                                            items={(module.lessons || []).map(
                                                                                (l) => l.id,
                                                                            )}
                                                                            strategy={verticalListSortingStrategy}
                                                                        >
                                                                            {(module.lessons || []).map((lesson) => {
                                                                                const mCount =
                                                                                    lesson.media?.length || 0;
                                                                                const qCount =
                                                                                    lesson.quizzes?.length || 0;
                                                                                const hCount =
                                                                                    (lesson.homeworkAssignments
                                                                                        ?.length || 0) +
                                                                                    (lesson.homework_assignments
                                                                                        ?.length || 0);
                                                                                const hasChildren =
                                                                                    mCount + qCount + hCount > 0;

                                                                                return (
                                                                                    <SortableBuilderLessonItem
                                                                                        key={lesson.id}
                                                                                        lesson={lesson}
                                                                                        isSelected={
                                                                                            selectedItem.type ===
                                                                                                'lesson' &&
                                                                                            selectedItem.id ===
                                                                                                lesson.id
                                                                                        }
                                                                                        onSelect={() =>
                                                                                            handleSelectLesson(
                                                                                                lesson,
                                                                                            )
                                                                                        }
                                                                                        onEdit={() =>
                                                                                            handleEditLesson(
                                                                                                lesson,
                                                                                            )
                                                                                        }
                                                                                        onDelete={() =>
                                                                                            setConfirmDelete({
                                                                                                type: 'lesson',
                                                                                                id: lesson.id,
                                                                                                title: lesson.title,
                                                                                                hasChildren,
                                                                                                counts: {
                                                                                                    media: mCount,
                                                                                                    quizzes: qCount,
                                                                                                    homework:
                                                                                                        hCount,
                                                                                                    lessons: 0,
                                                                                                },
                                                                                            })
                                                                                        }
                                                                                    />
                                                                                );
                                                                            })}
                                                                        </SortableContext>
                                                                    </DndContext>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        className="mx-2 mt-2 h-10 w-[calc(100%-1rem)] border-2 border-dashed border-brand-blue/20 text-[10px] font-black tracking-widest text-brand-blue uppercase hover:border-brand-blue hover:bg-brand-blue/10"
                                                                        onClick={() => {
                                                                            setActiveModuleId(module.id);
                                                                            setIsLessonModalOpen(true);
                                                                        }}
                                                                    >
                                                                        <Plus className="mr-2 h-3 w-3" />
                                                                        Nueva Lección
                                                                    </Button>
                                                                </div>
                                                            </AccordionContent>
                                                        </>
                                                    )}
                                                </SortableBuilderModuleItem>
                                            ))}
                                        </Accordion>
                                    </SortableContext>
                                </DndContext>
                            )}
                        </div>
                    </aside>

                    <main className="flex-1 overflow-y-auto bg-white">
                        {activeNode ? (
                            <div className="w-full space-y-12 p-8 lg:p-12">
                                <div className="animate-in fade-in slide-in-from-top-4 flex flex-wrap items-center justify-between gap-4 duration-500">
                                    <div className="mr-4 flex-1">
                                        {isEditingLessonTitle ? (
                                            <form
                                                onSubmit={handleUpdateLessonTitle}
                                                className="flex max-w-2xl items-center gap-2"
                                            >
                                                <Input
                                                    autoFocus
                                                    value={lessonTitleForm.data.title}
                                                    onChange={(e) =>
                                                        lessonTitleForm.setData(
                                                            'title',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="h-14 rounded-2xl border-2 border-brand-blue text-3xl font-black tracking-tighter text-brand-navy uppercase ring-offset-0 focus-visible:ring-0"
                                                />
                                                <Button
                                                    type="submit"
                                                    disabled={lessonTitleForm.processing}
                                                    className="h-14 w-14 rounded-2xl bg-brand-blue shadow-lg shadow-brand-blue/20"
                                                >
                                                    <Save className="h-6 w-6" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setIsEditingLessonTitle(false)
                                                    }
                                                    className="h-14 w-14 rounded-2xl text-muted-foreground"
                                                >
                                                    <X className="h-6 w-6" />
                                                </Button>
                                            </form>
                                        ) : (
                                            <div
                                                className="group/title flex cursor-pointer items-center gap-4"
                                                onClick={() =>
                                                    setIsEditingLessonTitle(true)
                                                }
                                            >
                                                <h2 className="text-3xl sm:text-4xl leading-tight font-black tracking-tight text-brand-navy">
                                                    {formatLessonTitle(activeNode.title)}
                                                </h2>
                                                <Pencil className="h-5 w-5 text-brand-blue opacity-0 transition-opacity group-hover/title:opacity-100" />
                                            </div>
                                        )}
                                        <div className="mt-4 flex flex-wrap items-center gap-2">
                                            <Badge
                                                variant="outline"
                                                className="rounded-full border-brand-navy/30 px-4 text-[9px] font-black tracking-widest text-brand-navy uppercase"
                                            >
                                                {isModuleSelected ? 'Módulo' : 'Lección'}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className="rounded-full border-brand-blue px-4 text-[9px] font-black tracking-widest text-brand-blue uppercase"
                                            >
                                                {activeNode.media?.length ?? 0} Recursos
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className="rounded-full border-orange-400 px-4 text-[9px] font-black tracking-widest text-orange-600 uppercase"
                                            >
                                                {activeQuiz?.type ?? 'Sin Examen'}
                                            </Badge>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3">
                                        {isModuleSelected && activeModule && (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    handleEditModule(activeModule)
                                                }
                                                className="h-12 rounded-2xl border-brand-navy/20 px-5 text-[10px] font-black tracking-widest text-brand-navy uppercase hover:bg-gray-50"
                                            >
                                                <Pencil className="mr-2 h-4 w-4" />
                                                Editar Módulo
                                            </Button>
                                        )}
                                        {!isModuleSelected && activeLesson && (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    handleEditLesson(activeLesson)
                                                }
                                                className="h-12 rounded-2xl border-brand-navy/20 px-5 text-[10px] font-black tracking-widest text-brand-navy uppercase hover:bg-gray-50"
                                            >
                                                <Pencil className="mr-2 h-4 w-4" />
                                                Editar Lección
                                            </Button>
                                        )}
                                        <Button
                                            variant="outline"
                                            asChild
                                            className="h-12 rounded-2xl border-brand-blue/30 px-5 text-[10px] font-black tracking-widest text-brand-blue uppercase hover:bg-brand-blue/5"
                                        >
                                            <Link
                                                href={`${prefix}/lessons/${activeNode.id}/material-pdfs`}
                                            >
                                                <FileText className="mr-2 h-4 w-4" />
                                                PDFs Interactivos
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            onClick={() => setIsPreviewModalOpen(true)}
                                            className="h-12 rounded-2xl px-6 text-[10px] font-black tracking-widest uppercase hover:bg-gray-50"
                                        >
                                            <Eye className="mr-2 h-4 w-4" /> Vista Previa
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            className="h-12 w-12 rounded-2xl text-destructive hover:bg-destructive/5"
                                            onClick={() => {
                                                const mCount = activeNode.media?.length || 0;
                                                const qCount =
                                                    activeNode.quizzes?.length || 0;
                                                const hCount = !isModuleSelected && activeLesson
                                                    ? (activeLesson.homeworkAssignments
                                                          ?.length || 0) +
                                                      (activeLesson.homework_assignments
                                                          ?.length || 0)
                                                    : 0;
                                                const lCount = isModuleSelected && activeModule
                                                    ? activeModule.lessons?.length || 0
                                                    : 0;
                                                const hasChildren =
                                                    mCount + qCount + hCount + lCount > 0;
                                                setConfirmDelete({
                                                    type: isModuleSelected
                                                        ? 'module'
                                                        : 'lesson',
                                                    id: activeNode.id,
                                                    title: activeNode.title,
                                                    hasChildren,
                                                    counts: {
                                                        media: mCount,
                                                        quizzes: qCount,
                                                        homework: hCount,
                                                        lessons: lCount,
                                                    },
                                                });
                                            }}
                                        >
                                            <Trash2 className="h-5 w-5" />
                                        </Button>
                                    </div>
                                </div>

                                <Tabs defaultValue="content" className="w-full">
                                    <TabsList className="sticky top-0 z-10 mb-10 h-16 w-fit justify-start gap-2 rounded-[2rem] bg-gray-100/80 p-1.5 px-2 shadow-inner backdrop-blur-sm">
                                        <TabsTrigger
                                            value="content"
                                            className="h-13 rounded-[1.5rem] px-8 text-[10px] font-black tracking-widest uppercase data-[state=active]:bg-white data-[state=active]:text-brand-navy data-[state=active]:shadow-xl"
                                        >
                                            <Layout className="mr-2 h-4 w-4" />
                                            Contenido & Media
                                        </TabsTrigger>
                                        <TabsTrigger
                                            value="quiz"
                                            className="h-13 rounded-[1.5rem] px-8 text-[10px] font-black tracking-widest uppercase data-[state=active]:bg-white data-[state=active]:text-brand-navy data-[state=active]:shadow-xl"
                                        >
                                            <HelpCircle className="mr-2 h-4 w-4" />
                                            Examen
                                        </TabsTrigger>
                                        {!isModuleSelected && (
                                            <TabsTrigger
                                                value="homework"
                                                className="h-13 rounded-[1.5rem] px-8 text-[10px] font-black tracking-widest uppercase data-[state=active]:bg-white data-[state=active]:text-brand-navy data-[state=active]:shadow-xl"
                                            >
                                                <FileText className="mr-2 h-4 w-4" />
                                                Tarea
                                            </TabsTrigger>
                                        )}
                                    </TabsList>

                                    <TabsContent
                                        value="content"
                                        className="animate-in fade-in slide-in-from-bottom-4 space-y-12 duration-500"
                                    >
                                        {/* Media Manager Section */}
                                        <section className="space-y-6">
                                            <div className="flex flex-wrap items-center justify-between gap-4 px-4">
                                                <div>
                                                    <h3 className="text-xl font-black tracking-tight text-brand-navy uppercase">
                                                        Recursos Multimedia
                                                    </h3>
                                                    <p className="text-xs font-medium text-muted-foreground italic">
                                                        Gestiona videos, imágenes, PDFs y
                                                        documentos de apoyo.
                                                    </p>
                                                </div>
                                                <div className="flex gap-2">
                                                    <Button
                                                        onClick={() =>
                                                            setIsMediaModalOpen(true)
                                                        }
                                                        className="h-11 rounded-2xl bg-brand-blue px-6 text-[10px] font-black tracking-widest uppercase shadow-lg shadow-brand-blue/20"
                                                    >
                                                        <Plus className="mr-2 h-4 w-4" />{' '}
                                                        Agregar Recurso
                                                    </Button>
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                                                {(activeNode.media?.length ?? 0) === 0 && (
                                                    <div className="col-span-full rounded-[2.5rem] border-2 border-dashed bg-gray-50 p-12 text-center">
                                                        <Video className="mx-auto mb-4 h-10 w-10 text-gray-300" />
                                                        <p className="text-xs text-muted-foreground italic">
                                                            Este elemento aún no tiene recursos
                                                            multimedia.
                                                        </p>
                                                    </div>
                                                )}
                                                {activeNode.media?.map((media) => {
                                                    const kind = (
                                                        media.tipo ||
                                                        media.file_type ||
                                                        ''
                                                    ).toLowerCase();
                                                    const rawPath =
                                                        media.ruta ||
                                                        media.file_path ||
                                                        '';
                                                    const isVideo =
                                                        kind === 'video' ||
                                                        kind === 'videoext';
                                                    const isImage =
                                                        kind === 'imagen' ||
                                                        kind === 'image';
                                                    const isDoc =
                                                        kind === 'archivo' ||
                                                        kind === 'document';
                                                    const isLink =
                                                        kind === 'liga' ||
                                                        kind === 'link';
                                                    const resolvedUrl =
                                                        rawPath.startsWith('http')
                                                            ? rawPath
                                                            : `/alumno/medias/stream/${encodeURIComponent(rawPath)}`;

                                                    return (
                                                        <Card
                                                            key={media.id}
                                                            className="group overflow-hidden rounded-[2rem] border-2 shadow-lg shadow-brand-navy/5 transition-all hover:border-brand-blue/20"
                                                        >
                                                            <CardContent className="p-0">
                                                                <div
                                                                    className={cn(
                                                                        'relative flex aspect-video items-center justify-center bg-gray-100 transition-colors',
                                                                        (isVideo ||
                                                                            isImage ||
                                                                            isDoc ||
                                                                            isLink) &&
                                                                            'cursor-pointer hover:bg-brand-blue/10',
                                                                    )}
                                                                    onClick={() => {
                                                                        if (isVideo) {
                                                                            setPreviewVideoUrl(
                                                                                rawPath,
                                                                            );
                                                                        } else if (
                                                                            resolvedUrl
                                                                        ) {
                                                                            window.open(
                                                                                resolvedUrl,
                                                                                '_blank',
                                                                                'noopener,noreferrer',
                                                                            );
                                                                        }
                                                                    }}
                                                                >
                                                                    {isVideo ? (
                                                                        <div className="flex flex-col items-center gap-2">
                                                                            <div className="flex h-12 w-12 items-center justify-center rounded-full bg-brand-blue text-white shadow-lg transition-transform group-hover:scale-110">
                                                                                <Play className="ml-0.5 h-6 w-6 fill-current" />
                                                                            </div>
                                                                            <span className="text-[10px] font-bold text-brand-navy/60">
                                                                                Clic para reproducir
                                                                            </span>
                                                                        </div>
                                                                    ) : isImage &&
                                                                      resolvedUrl ? (
                                                                        <img
                                                                            src={
                                                                                resolvedUrl
                                                                            }
                                                                            alt={
                                                                                media.title
                                                                            }
                                                                            className="h-full w-full object-cover"
                                                                        />
                                                                    ) : isDoc ? (
                                                                        <div className="flex flex-col items-center gap-2 text-brand-navy/70">
                                                                            <FileText className="h-10 w-10 text-brand-blue" />
                                                                            <span className="text-[10px] font-bold">
                                                                                Clic para abrir PDF
                                                                            </span>
                                                                        </div>
                                                                    ) : isLink ? (
                                                                        <div className="flex flex-col items-center gap-2 text-brand-navy/70">
                                                                            <ExternalLink className="h-10 w-10 text-brand-blue" />
                                                                            <span className="text-[10px] font-bold">
                                                                                Clic para abrir enlace
                                                                            </span>
                                                                        </div>
                                                                    ) : (
                                                                        <ImageIcon className="h-10 w-10 text-gray-300" />
                                                                    )}
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={(e) => {
                                                                            e.stopPropagation();
                                                                            handleDeleteMedia(
                                                                                media.id,
                                                                            );
                                                                        }}
                                                                        className="absolute top-3 right-3 h-10 w-10 rounded-xl bg-white/80 text-destructive opacity-0 backdrop-blur-sm transition-all group-hover:opacity-100 hover:bg-destructive hover:text-white"
                                                                    >
                                                                        <Trash2 className="h-4 w-4" />
                                                                    </Button>
                                                                </div>
                                                                <div className="border-t-2 p-4">
                                                                    <div className="mb-1 flex items-center justify-between gap-2">
                                                                        <span className="text-[9px] font-black tracking-widest text-brand-blue uppercase">
                                                                            {kind ||
                                                                                media.file_type}
                                                                        </span>
                                                                        {isDoc && (
                                                                            <Badge
                                                                                variant="outline"
                                                                                className="px-1.5 py-0 text-[9px] font-bold"
                                                                            >
                                                                                {media.is_downloadable
                                                                                    ? 'Descargable'
                                                                                    : 'Solo lectura'}
                                                                            </Badge>
                                                                        )}
                                                                    </div>
                                                                    <h4 className="line-clamp-1 text-sm font-bold text-brand-navy">
                                                                        {media.title}
                                                                    </h4>
                                                                    <p className="mt-1 truncate text-[10px] text-muted-foreground">
                                                                        {rawPath}
                                                                    </p>
                                                                </div>
                                                            </CardContent>
                                                        </Card>
                                                    );
                                                })}
                                            </div>
                                        </section>

                                        <Separator className="bg-brand-navy/5" />

                                        {/* Rich Text Editor Section */}
                                        <Card className="overflow-hidden rounded-[3rem] border-2 border-brand-navy/5 shadow-2xl shadow-brand-navy/5">
                                            <CardContent className="space-y-8 p-10">
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <Label className="mb-1 flex items-center gap-2 text-xs font-black tracking-widest text-brand-navy uppercase">
                                                            Editor de Contenido Teórico
                                                        </Label>
                                                        <p className="text-[11px] text-muted-foreground italic">
                                                            Redacta el contenido principal en
                                                            formato enriquecido.
                                                        </p>
                                                    </div>
                                                    <Button
                                                        onClick={handleSaveContent}
                                                        disabled={contentForm.processing}
                                                        className="h-12 rounded-2xl bg-brand-navy px-10 font-black tracking-widest uppercase shadow-lg shadow-brand-navy/20"
                                                    >
                                                        Guardar Texto
                                                    </Button>
                                                </div>
                                                <RichTextEditor
                                                    variant="full"
                                                    minHeightClassName="min-h-[420px]"
                                                    content={contentForm.data.content}
                                                    onChange={(val) =>
                                                        contentForm.setData('content', val)
                                                    }
                                                    imageUploadUrl={`${prefix}/editor/upload-image`}
                                                    imageUploadExtraData={{ course_id: course.id }}
                                                    placeholder="Redacta el contenido teórico de la lección..."
                                                />
                                            </CardContent>
                                        </Card>
                                    </TabsContent>

                                    <TabsContent
                                        value="quiz"
                                        className="animate-in fade-in slide-in-from-bottom-4 space-y-8 duration-500"
                                    >
                                        <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
                                            <Card className="h-fit overflow-hidden rounded-[2.5rem] border-2 border-orange-100/50 shadow-xl shadow-orange-100/20 lg:col-span-5">
                                                <CardHeader className="flex-row items-center justify-between space-y-0 border-b border-orange-100 bg-orange-50/50 p-6">
                                                    <CardTitle className="flex items-center gap-2 text-[10px] font-black tracking-widest text-orange-700 uppercase">
                                                        <Settings className="h-4 w-4" />{' '}
                                                        Configuración
                                                    </CardTitle>
                                                    <div className="flex items-center gap-2">
                                                        {activeQuiz ? (
                                                            <>
                                                                <Badge className="bg-emerald-100 text-emerald-800 border-emerald-200 text-[9px] font-black uppercase">
                                                                    Activo
                                                                </Badge>
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    title="Eliminar examen"
                                                                    className="h-8 w-8 text-destructive hover:bg-destructive/10"
                                                                    onClick={() =>
                                                                        setConfirmDelete({
                                                                            type: 'quiz',
                                                                            id: activeQuiz.id,
                                                                            title: activeQuiz.title || 'Evaluación',
                                                                            hasChildren: false,
                                                                        })
                                                                    }
                                                                >
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            </>
                                                        ) : (
                                                            <Badge variant="outline" className="text-[9px] font-bold text-orange-600 border-orange-200">
                                                                Sin guardar
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </CardHeader>
                                                <CardContent className="space-y-4 p-6">
                                                    <div className="grid gap-1.5">
                                                        <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                            Categoría Oficial
                                                        </Label>
                                                        <Select
                                                            value={quizForm.data.type}
                                                            onValueChange={(val) =>
                                                                quizForm.setData('type', val)
                                                            }
                                                        >
                                                            <SelectTrigger className="h-11 rounded-xl border-orange-100 bg-white text-sm font-bold">
                                                                <SelectValue placeholder="Seleccionar Tipo" />
                                                            </SelectTrigger>
                                                            <SelectContent className="rounded-2xl border-2">
                                                                {QUIZ_TYPES.map((type) => (
                                                                    <SelectItem
                                                                        key={type}
                                                                        value={type}
                                                                        className="py-3 font-bold"
                                                                    >
                                                                        {type}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                    </div>

                                                    <div className="grid gap-1.5">
                                                        <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                            Título del Examen
                                                        </Label>
                                                        <Input
                                                            value={quizForm.data.title}
                                                            onChange={(e) =>
                                                                quizForm.setData(
                                                                    'title',
                                                                    e.target.value,
                                                                )
                                                            }
                                                            className="h-11 rounded-xl border-orange-100 font-bold"
                                                        />
                                                    </div>

                                                    <div className="grid grid-cols-2 gap-3">
                                                        <div className="grid gap-1.5">
                                                            <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                                Tiempo (min)
                                                            </Label>
                                                            <Input
                                                                type="number"
                                                                min={0}
                                                                value={quizForm.data.time_limit}
                                                                onChange={(e) =>
                                                                    quizForm.setData(
                                                                        'time_limit',
                                                                        Math.max(
                                                                            0,
                                                                            parseInt(
                                                                                e.target.value ||
                                                                                    '0',
                                                                                10,
                                                                            ),
                                                                        ),
                                                                    )
                                                                }
                                                                className="h-11 rounded-xl border-orange-100 font-bold"
                                                            />
                                                            <span className="text-[10px] text-muted-foreground">
                                                                {minutesToTimeString(
                                                                    quizForm.data.time_limit,
                                                                )}
                                                            </span>
                                                        </div>

                                                        <div className="grid gap-1.5">
                                                            <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                                Intentos
                                                            </Label>
                                                            <Input
                                                                type="number"
                                                                min={1}
                                                                value={
                                                                    quizForm.data
                                                                        .attempts_allowed
                                                                }
                                                                onChange={(e) =>
                                                                    quizForm.setData(
                                                                        'attempts_allowed',
                                                                        Math.max(
                                                                            1,
                                                                            parseInt(
                                                                                e.target.value ||
                                                                                    '1',
                                                                                10,
                                                                            ),
                                                                        ),
                                                                    )
                                                                }
                                                                className="h-11 rounded-xl border-orange-100 font-bold"
                                                            />
                                                        </div>
                                                    </div>

                                                    <div className="grid gap-1.5">
                                                        <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                            Calif. Mínima (%)
                                                        </Label>
                                                        <Input
                                                            type="number"
                                                            step="0.01"
                                                            min={0}
                                                            max={100}
                                                            value={quizForm.data.passing_score}
                                                            onChange={(e) =>
                                                                quizForm.setData(
                                                                    'passing_score',
                                                                    parseFloat(
                                                                        e.target.value || '0',
                                                                    ),
                                                                )
                                                            }
                                                            className="h-11 rounded-xl border-orange-100 font-bold"
                                                        />
                                                        {quizForm.data.type !== 'ENARM' && (
                                                            <span className="text-[10px] text-muted-foreground">
                                                                Meta equivalente:{' '}
                                                                {Math.round(
                                                                    700 +
                                                                        (Number(quizForm.data.passing_score || 0) /
                                                                            100) *
                                                                            600,
                                                                )}{' '}
                                                                pts en escala CENEVAL (700–1300)
                                                            </span>
                                                        )}
                                                    </div>

                                                    <div className="grid grid-cols-2 gap-3">
                                                        <div className="grid gap-1.5">
                                                            <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                                Caducidad Retro (días)
                                                            </Label>
                                                            <Input
                                                                type="number"
                                                                min={0}
                                                                value={
                                                                    quizForm.data
                                                                        .tiempo_caducidad
                                                                }
                                                                onChange={(e) =>
                                                                    quizForm.setData(
                                                                        'tiempo_caducidad',
                                                                        e.target.value,
                                                                    )
                                                                }
                                                                placeholder="20"
                                                                className="h-11 rounded-xl border-orange-100 font-bold"
                                                            />
                                                            <span className="text-[11px] font-medium text-neutral-500">
                                                                Días tras terminar para abrir retro
                                                            </span>
                                                        </div>

                                                        <div className="grid gap-1.5">
                                                            <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                                Vigencia Retro (min)
                                                            </Label>
                                                            <Input
                                                                type="number"
                                                                min={1}
                                                                value={
                                                                    quizForm.data
                                                                        .tiempo_vigencia
                                                                }
                                                                onChange={(e) =>
                                                                    quizForm.setData(
                                                                        'tiempo_vigencia',
                                                                        e.target.value,
                                                                    )
                                                                }
                                                                placeholder="10"
                                                                className="h-11 rounded-xl border-orange-100 font-bold"
                                                            />
                                                            <span className="text-[10px] text-muted-foreground">
                                                                {minutesToTimeString(
                                                                    Number(
                                                                        quizForm.data
                                                                            .tiempo_vigencia ||
                                                                            0,
                                                                    ),
                                                                )}
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <div className="grid gap-1.5">
                                                        <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                            Modo de Retroalimentación
                                                        </Label>
                                                        <Select
                                                            value={quizForm.data.feedback_scope}
                                                            onValueChange={(val) =>
                                                                quizForm.setData('feedback_scope', val)
                                                            }
                                                        >
                                                            <SelectTrigger className="h-11 rounded-xl border-orange-100 bg-white text-sm font-bold">
                                                                <SelectValue placeholder="Seleccionar alcance" />
                                                            </SelectTrigger>
                                                            <SelectContent className="rounded-2xl border-2">
                                                                <SelectItem value="incorrect_only" className="py-2.5 font-bold">
                                                                    Solo incorrectas y sin responder (Clásico)
                                                                </SelectItem>
                                                                <SelectItem value="all" className="py-2.5 font-bold">
                                                                    Todos los reactivos (Retroalimentación completa)
                                                                </SelectItem>
                                                                <SelectItem value="correct_only" className="py-2.5 font-bold">
                                                                    Solo reactivos correctos
                                                                </SelectItem>
                                                                <SelectItem value="none" className="py-2.5 font-bold">
                                                                    Sin detalle de reactivos (Solo calificación)
                                                                </SelectItem>
                                                            </SelectContent>
                                                        </Select>
                                                    </div>

                                                    <div className="flex items-center justify-between gap-3 rounded-xl border border-orange-100 bg-orange-50/40 p-3.5">
                                                        <div className="space-y-0.5">
                                                            <Label className="text-xs font-black text-orange-950">
                                                                Bloquear retroceso de reactivos (Modo CENEVAL)
                                                            </Label>
                                                            <p className="text-[11px] leading-snug text-orange-900/70">
                                                                Una vez que el alumno avanza al siguiente reactivo, no podrá regresar ni cambiar respuestas anteriores.
                                                            </p>
                                                        </div>
                                                        <Switch
                                                            checked={Boolean(quizForm.data.prevent_backtrack)}
                                                            onCheckedChange={(checked) =>
                                                                quizForm.setData('prevent_backtrack', Boolean(checked))
                                                            }
                                                        />
                                                    </div>

                                                    <div className="flex items-center justify-between gap-3 rounded-xl border border-orange-100 bg-orange-50/40 p-3.5">
                                                        <div className="space-y-0.5">
                                                            <Label className="text-xs font-black text-orange-950">
                                                                Orden aleatorio de preguntas
                                                            </Label>
                                                            <p className="text-[11px] leading-snug text-orange-900/70">
                                                                Presenta los reactivos y casos clínicos en un orden distinto para cada alumno e intento.
                                                            </p>
                                                        </div>
                                                        <Switch
                                                            checked={Boolean(quizForm.data.shuffle_questions)}
                                                            onCheckedChange={(checked) =>
                                                                quizForm.setData('shuffle_questions', Boolean(checked))
                                                            }
                                                        />
                                                    </div>

                                                    <div className="flex items-center justify-between gap-3 rounded-xl border border-orange-100 bg-orange-50/40 p-3.5">
                                                        <div className="space-y-0.5">
                                                            <Label className="text-xs font-black text-orange-950">
                                                                Orden aleatorio de respuestas
                                                            </Label>
                                                            <p className="text-[11px] leading-snug text-orange-900/70">
                                                                Mezcla también el orden de las opciones de respuesta dentro de cada pregunta.
                                                            </p>
                                                        </div>
                                                        <Switch
                                                            checked={Boolean(quizForm.data.shuffle_answers)}
                                                            onCheckedChange={(checked) =>
                                                                quizForm.setData('shuffle_answers', Boolean(checked))
                                                            }
                                                        />
                                                    </div>

                                                    <div className="grid gap-1.5">
                                                        <Label className="text-[10px] font-black tracking-widest text-orange-800/60 uppercase">
                                                            Descripción / Instrucciones
                                                        </Label>
                                                        <RichTextEditor
                                                            variant="standard"
                                                            minHeightClassName="min-h-[120px]"
                                                            content={quizForm.data.description}
                                                            onChange={(val) =>
                                                                quizForm.setData(
                                                                    'description',
                                                                    normalizeOptionalRichHtml(val),
                                                                )
                                                            }
                                                            placeholder="Indicaciones previas para el sustentante..."
                                                        />
                                                    </div>

                                                    <Button
                                                        onClick={handleSaveQuiz}
                                                        disabled={quizForm.processing}
                                                        className="mt-2 h-12 w-full rounded-xl bg-orange-600 text-[10px] font-black tracking-widest uppercase shadow-lg shadow-orange-600/20 hover:bg-orange-700"
                                                    >
                                                        <Save className="mr-2 h-4 w-4" />
                                                        Guardar Ajustes
                                                    </Button>
                                                </CardContent>
                                            </Card>

                                            <div className="space-y-6 lg:col-span-7">
                                                <div className="flex flex-wrap items-center justify-between gap-3 px-4">
                                                    <div>
                                                        <h3 className="text-xl font-black tracking-tight text-brand-navy uppercase">
                                                            Banco de Preguntas (
                                                            {activeQuiz?.questions.length ?? 0})
                                                        </h3>
                                                        <p className="text-xs font-medium text-muted-foreground italic">
                                                            Opción múltiple con soporte de
                                                            puntaje decimal, slug e imagen.
                                                        </p>
                                                    </div>
                                                    <div className="flex flex-wrap gap-2">
                                                        {activeQuiz && (activeQuiz.questions?.length ?? 0) > 0 && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    setConfirmDelete({
                                                                        type: 'clear_questions',
                                                                        id: activeQuiz.id,
                                                                        title: `todas las ${activeQuiz.questions.length} preguntas de "${activeQuiz.title}"`,
                                                                        hasChildren: false,
                                                                    })
                                                                }
                                                                className="h-11 rounded-2xl border-destructive/40 px-4 text-[10px] font-black tracking-widest text-destructive uppercase hover:bg-destructive hover:text-white"
                                                            >
                                                                <Trash2 className="mr-2 h-3.5 w-3.5" />
                                                                Vaciar
                                                            </Button>
                                                        )}
                                                        {activeQuiz && (
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-11 rounded-2xl border-emerald-600 px-5 text-[10px] font-black tracking-widest text-emerald-700 uppercase hover:bg-emerald-600 hover:text-white"
                                                            >
                                                                <a
                                                                    href={`${prefix}/quizzes/${activeQuiz.id}/export-questions`}
                                                                >
                                                                    <Download className="mr-2 h-3.5 w-3.5" />
                                                                    Exportar
                                                                </a>
                                                            </Button>
                                                        )}
                                                        <Button
                                                            onClick={() =>
                                                                setIsImportModalOpen(true)
                                                            }
                                                            disabled={!activeQuiz}
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-11 rounded-2xl border-brand-navy px-5 text-[10px] font-black tracking-widest text-brand-navy uppercase hover:bg-brand-navy hover:text-white"
                                                        >
                                                            <FileText className="mr-2 h-3.5 w-3.5" />{' '}
                                                            Importar
                                                        </Button>
                                                        <Button
                                                            onClick={openNewQuestionModal}
                                                            disabled={!activeQuiz}
                                                            size="sm"
                                                            className="h-11 rounded-2xl bg-brand-blue px-5 text-[10px] font-black tracking-widest uppercase"
                                                        >
                                                            <Plus className="mr-2 h-3.5 w-3.5" />{' '}
                                                            Nueva Pregunta
                                                        </Button>
                                                    </div>
                                                </div>

                                                {activeQuiz?.questions.length === 0 && (
                                                    <div className="rounded-[3rem] border-2 border-dashed bg-gray-50 p-20 text-center">
                                                        <HelpCircle className="mx-auto mb-4 h-12 w-12 text-gray-200" />
                                                        <p className="text-xs text-muted-foreground italic">
                                                            No has añadido preguntas a este
                                                            examen.
                                                        </p>
                                                    </div>
                                                )}

                                                {activeQuiz?.questions.map((q, idx) => {
                                                    const qImage = q.image || q.imagen;

                                                    return (
                                                        <Card
                                                            key={q.id}
                                                            className="overflow-hidden rounded-[2.5rem] border-2 shadow-xl shadow-brand-navy/5 transition-all hover:border-brand-blue/20"
                                                        >
                                                            <CardContent className="space-y-6 p-8">
                                                                <div className="flex items-start justify-between gap-4">
                                                                    <div className="flex items-start gap-4">
                                                                        <Badge className="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-brand-navy text-lg font-black text-white">
                                                                            {idx + 1}
                                                                        </Badge>
                                                                        <div className="space-y-2">
                                                                            <div className="flex flex-wrap items-center gap-2">
                                                                                <Badge
                                                                                    variant="secondary"
                                                                                    className="text-[10px] font-bold"
                                                                                >
                                                                                    {q.points} pts
                                                                                </Badge>
                                                                                {q.slug && (
                                                                                    <Badge
                                                                                        variant="outline"
                                                                                        className="font-mono text-[10px]"
                                                                                    >
                                                                                        {q.slug}
                                                                                    </Badge>
                                                                                )}
                                                                            </div>
                                                                            <MathHtml
                                                                                html={q.text}
                                                                                className="prose prose-sm max-w-none text-base leading-snug font-bold text-brand-navy"
                                                                            />
                                                                            {qImage && (
                                                                                <img
                                                                                    src={
                                                                                        qImage.startsWith(
                                                                                            'http',
                                                                                        )
                                                                                            ? qImage
                                                                                            : `${prefix}/preguntas/imagen/${qImage}`
                                                                                    }
                                                                                    alt={`Imagen pregunta ${idx + 1}`}
                                                                                    className="mt-2 max-h-48 rounded-xl border object-contain"
                                                                                />
                                                                            )}
                                                                            {q.explanation && (
                                                                                <div className="mt-2 rounded-xl border border-amber-200/60 bg-amber-50/70 px-3 py-2 text-xs text-muted-foreground">
                                                                                    <strong className="mb-1 block text-amber-800">
                                                                                        Retroalimentación:
                                                                                    </strong>
                                                                                    <MathHtml
                                                                                        html={q.explanation}
                                                                                        className="prose prose-xs max-w-none"
                                                                                    />
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                    <div className="flex shrink-0 items-center gap-1">
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            onClick={() =>
                                                                                openEditQuestionModal(
                                                                                    q,
                                                                                )
                                                                            }
                                                                            className="h-10 w-10 rounded-xl text-brand-blue hover:bg-brand-blue/10"
                                                                            title="Editar pregunta"
                                                                        >
                                                                            <Pencil className="h-4 w-4" />
                                                                        </Button>
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            disabled={deletingInFlight}
                                                                            onClick={() =>
                                                                                handleDeleteQuestion(
                                                                                    q,
                                                                                )
                                                                            }
                                                                            className="h-10 w-10 rounded-xl text-destructive hover:bg-destructive/5"
                                                                            title="Eliminar pregunta"
                                                                        >
                                                                            <Trash2 className="h-4 w-4" />
                                                                        </Button>
                                                                    </div>
                                                                </div>
                                                                <div className="grid grid-cols-1 gap-3 pl-14 md:grid-cols-2">
                                                                    {q.answers.map((a, aidx) => {
                                                                        const aImage = a.image || a.imagen;

                                                                        return (
                                                                            <div
                                                                                key={a.id ?? aidx}
                                                                                className={cn(
                                                                                    'flex items-start gap-3 rounded-2xl border-2 p-4 text-[11px] font-bold transition-all',
                                                                                    a.is_correct
                                                                                        ? 'border-green-200 bg-green-50 text-green-700 shadow-sm'
                                                                                        : 'border-gray-100 bg-gray-50/50 text-gray-500',
                                                                                )}
                                                                            >
                                                                                {a.is_correct ? (
                                                                                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 fill-green-600 text-white" />
                                                                                ) : (
                                                                                    <div className="mt-0.5 h-4 w-4 shrink-0 rounded-full border-2 border-gray-300" />
                                                                                )}
                                                                                <div className="min-w-0 flex-1 space-y-1.5">
                                                                                    <MathHtml
                                                                                        html={a.text}
                                                                                        className="prose prose-xs max-w-none"
                                                                                    />
                                                                                    {aImage && (
                                                                                        <img
                                                                                            src={
                                                                                                aImage.startsWith(
                                                                                                    'http',
                                                                                                )
                                                                                                    ? aImage
                                                                                                    : `${prefix}/preguntas/imagen/${aImage}`
                                                                                            }
                                                                                            alt={`Imagen opción ${String.fromCharCode(65 + aidx)}`}
                                                                                            className="max-h-24 rounded-lg border object-contain"
                                                                                        />
                                                                                    )}
                                                                                </div>
                                                                            </div>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </CardContent>
                                                        </Card>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    </TabsContent>

                                    <TabsContent
                                        value="homework"
                                        className="animate-in fade-in slide-in-from-bottom-4 duration-500"
                                    >
                                        <Card className="overflow-hidden rounded-[3rem] border-2 border-brand-navy/5 shadow-2xl shadow-brand-navy/5">
                                            <CardContent className="space-y-8 p-10">
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <h3 className="text-xl font-black tracking-tight text-brand-navy uppercase">
                                                            Actividad Práctica / Tarea
                                                        </h3>
                                                        <p className="text-xs font-medium text-muted-foreground italic">
                                                            Define instrucciones para que el
                                                            alumno entregue su trabajo.
                                                        </p>
                                                    </div>
                                                    <Button
                                                        onClick={handleSaveHomework}
                                                        disabled={homeworkForm.processing}
                                                        className="h-12 rounded-2xl bg-brand-blue px-10 font-black tracking-widest uppercase shadow-lg shadow-brand-blue/20"
                                                    >
                                                        Guardar Tarea
                                                    </Button>
                                                </div>
                                                <div className="grid grid-cols-1 gap-8 md:grid-cols-2">
                                                    <div className="grid gap-2">
                                                        <Label className="text-[10px] font-black tracking-widest text-brand-navy uppercase">
                                                            Título
                                                        </Label>
                                                        <Input
                                                            value={homeworkForm.data.title}
                                                            onChange={(e) =>
                                                                homeworkForm.setData(
                                                                    'title',
                                                                    e.target.value,
                                                                )
                                                            }
                                                            placeholder={`Tarea: "${activeLesson?.title || ''}"`}
                                                            className="h-12 rounded-xl border-2 font-bold"
                                                        />
                                                        <div className="flex flex-wrap gap-2 pt-1">
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                className="h-7 rounded-lg text-[10px] font-bold"
                                                                onClick={() =>
                                                                    homeworkForm.setData(
                                                                        'title',
                                                                        `Tarea: "${activeLesson?.title || ''}"`,
                                                                    )
                                                                }
                                                            >
                                                                Usar nombre del tema
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                className="h-7 rounded-lg text-[10px] font-bold"
                                                                onClick={() =>
                                                                    homeworkForm.setData(
                                                                        'title',
                                                                        'Tarea de refuerzo',
                                                                    )
                                                                }
                                                            >
                                                                Tarea de refuerzo
                                                            </Button>
                                                        </div>
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <div className="flex items-center justify-between rounded-xl border-2 border-brand-navy/10 bg-gray-50/70 px-4 py-2.5">
                                                            <div>
                                                                <Label className="text-[10px] font-black tracking-widest text-brand-navy uppercase">
                                                                    Evaluar con puntaje
                                                                </Label>
                                                                <p className="text-[11px] text-muted-foreground">
                                                                    {homeworkForm.data.has_points
                                                                        ? 'Se mostrará el puntaje máximo en la tarea.'
                                                                        : 'Solo control de entrega (Sin calificación).'}
                                                                </p>
                                                            </div>
                                                            <Switch
                                                                checked={Boolean(homeworkForm.data.has_points)}
                                                                onCheckedChange={(checked) =>
                                                                    homeworkForm.setData(
                                                                        'has_points',
                                                                        Boolean(checked),
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                        {homeworkForm.data.has_points && (
                                                            <Input
                                                                type="number"
                                                                min={1}
                                                                value={homeworkForm.data.points}
                                                                onChange={(e) =>
                                                                    homeworkForm.setData(
                                                                        'points',
                                                                        parseInt(
                                                                            e.target.value || '0',
                                                                            10,
                                                                        ),
                                                                    )
                                                                }
                                                                className="h-12 rounded-xl border-2 font-bold"
                                                            />
                                                        )}
                                                    </div>
                                                </div>
                                                <div className="grid gap-2">
                                                    <Label className="text-[10px] font-black tracking-widest text-brand-navy uppercase">
                                                        Instrucciones Detalladas
                                                    </Label>
                                                    <RichTextEditor
                                                        variant="standard"
                                                        minHeightClassName="min-h-[220px]"
                                                        content={homeworkForm.data.description}
                                                        onChange={(val) =>
                                                            homeworkForm.setData(
                                                                'description',
                                                                normalizeOptionalRichHtml(val),
                                                            )
                                                        }
                                                        placeholder="Escribe aquí los pasos que el estudiante debe seguir..."
                                                    />
                                                </div>
                                            </CardContent>
                                        </Card>
                                    </TabsContent>
                                </Tabs>
                            </div>
                        ) : (
                            <div className="flex h-full items-center justify-center bg-white p-12 text-center">
                                <div className="animate-in zoom-in max-w-md space-y-6 duration-700">
                                    <div className="mx-auto mb-8 flex h-28 w-28 items-center justify-center rounded-[3rem] bg-brand-blue shadow-2xl shadow-brand-blue/30">
                                        <Layout className="h-14 w-14 text-white" />
                                    </div>
                                    <div className="space-y-2">
                                        <h2 className="text-4xl font-black tracking-tighter text-brand-navy uppercase">
                                            Panel de Construcción
                                        </h2>
                                        <p className="font-bold tracking-wide text-muted-foreground italic">
                                            Selecciona una lección del panel lateral para
                                            comenzar a inyectar contenido pedagógico.
                                        </p>
                                    </div>
                                    <div className="flex items-center justify-center gap-4 pt-6 text-[10px] font-black tracking-widest text-brand-navy/30 uppercase">
                                        <span className="flex items-center gap-1">
                                            <Video className="h-3 w-3" /> Multimedia
                                        </span>
                                        <span>•</span>
                                        <span className="flex items-center gap-1">
                                            <HelpCircle className="h-3 w-3" /> Exámenes
                                        </span>
                                        <span>•</span>
                                        <span className="flex items-center gap-1">
                                            <FileText className="h-3 w-3" /> Tareas
                                        </span>
                                    </div>
                                </div>
                            </div>
                        )}
                    </main>
                </div>
            </div>

            {/* Modal New Lesson */}
            <Dialog open={isLessonModalOpen} onOpenChange={setIsLessonModalOpen}>
                <DialogContent className="rounded-[2.5rem] border-2 shadow-2xl">
                    <DialogHeader>
                        <DialogTitle className="font-black tracking-tight uppercase">
                            Nueva Lección
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleAddLesson} className="space-y-4 py-4">
                        <div className="grid gap-2">
                            <Label className="font-bold">Título de la Lección</Label>
                            <Input
                                value={lessonForm.data.title}
                                onChange={(e) =>
                                    lessonForm.setData('title', e.target.value)
                                }
                                placeholder="Ej: Anatomía del cráneo"
                                className="h-12 rounded-xl border-2"
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="submit"
                                disabled={lessonForm.processing}
                                className="h-12 rounded-xl bg-brand-blue px-10 font-black tracking-widest uppercase"
                            >
                                Crear Lección
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Edit Module */}
            <Dialog
                open={isEditModuleModalOpen}
                onOpenChange={setIsEditModuleModalOpen}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto rounded-[2.5rem] border-2 shadow-2xl sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="font-black tracking-tight uppercase">
                            Editar Módulo
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleUpdateModule} className="space-y-5 py-4">
                        <div className="grid gap-2">
                            <Label className="font-bold">Título del Módulo *</Label>
                            <Input
                                required
                                value={editModuleState.title}
                                onChange={(e) =>
                                    setEditModuleState((prev) => ({
                                        ...prev,
                                        title: e.target.value,
                                    }))
                                }
                                placeholder="Ej: Introducción a la Anatomía"
                                className="h-12 rounded-xl border-2"
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-2xl border-2 border-brand-navy/5 bg-gray-50/70 px-4 py-3">
                            <div>
                                <Label className="font-bold text-brand-navy">
                                    Módulo Activo
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Si está desactivado, los alumnos no podrán verlo.
                                </p>
                            </div>
                            <Switch
                                checked={editModuleState.is_active}
                                onCheckedChange={(val) =>
                                    setEditModuleState((prev) => ({
                                        ...prev,
                                        is_active: val,
                                    }))
                                }
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label className="font-bold">Imagen del Módulo</Label>
                            <div className="flex flex-col gap-3 rounded-2xl border-2 border-dashed border-brand-blue/25 bg-brand-blue/5 p-4">
                                <label className="flex cursor-pointer items-center gap-3 text-xs font-bold text-brand-navy">
                                    <UploadCloud className="h-5 w-5 text-brand-blue" />
                                    <span>
                                        {editModuleState.imageFile
                                            ? editModuleState.imageFile.name
                                            : 'Cambiar o subir imagen (JPG, PNG, WEBP)'}
                                    </span>
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] || null;
                                            setEditModuleState((prev) => ({
                                                ...prev,
                                                imageFile: file,
                                                removeImage: false,
                                                imagePreview: file
                                                    ? URL.createObjectURL(file)
                                                    : prev.imagePreview,
                                            }));
                                        }}
                                    />
                                </label>
                                {editModuleState.imagePreview && (
                                    <div className="flex items-center gap-4">
                                        <img
                                            src={editModuleState.imagePreview}
                                            alt="Vista previa del módulo"
                                            className="h-20 w-20 rounded-xl border object-cover"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setEditModuleState((prev) => ({
                                                    ...prev,
                                                    imageFile: null,
                                                    imagePreview: null,
                                                    removeImage: true,
                                                }))
                                            }
                                            className="text-xs text-destructive"
                                        >
                                            <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                            Eliminar imagen
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label className="font-bold">
                                Descripción / Contenido del Módulo
                            </Label>
                            <RichTextEditor
                                variant="standard"
                                minHeightClassName="min-h-[180px]"
                                content={editModuleState.content}
                                onChange={(val) =>
                                    setEditModuleState((prev) => ({
                                        ...prev,
                                        content: val,
                                    }))
                                }
                                imageUploadUrl={`${prefix}/editor/upload-image`}
                                imageUploadExtraData={{ course_id: course.id }}
                                placeholder="Describe los objetivos o contenido introductorio del módulo..."
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setIsEditModuleModalOpen(false)}
                                className="h-12 text-[10px] font-black tracking-widest uppercase"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={editModuleState.processing}
                                className="h-12 rounded-xl bg-brand-blue px-8 font-bold tracking-widest uppercase shadow-lg shadow-brand-blue/20"
                            >
                                {editModuleState.processing
                                    ? 'Actualizando...'
                                    : 'Actualizar Módulo'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Edit Lesson */}
            <Dialog
                open={isEditLessonModalOpen}
                onOpenChange={setIsEditLessonModalOpen}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto rounded-[2.5rem] border-2 shadow-2xl sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="font-black tracking-tight uppercase">
                            Editar Lección / Portada
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleUpdateLesson} className="space-y-5 py-4">
                        <div className="grid gap-2">
                            <Label className="font-bold">Título de la Lección *</Label>
                            <Input
                                required
                                value={editLessonState.title}
                                onChange={(e) =>
                                    setEditLessonState((prev) => ({
                                        ...prev,
                                        title: e.target.value,
                                    }))
                                }
                                placeholder="Ej: Simulador Digital - Atención Nutricia"
                                className="h-12 rounded-xl border-2"
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-2xl border-2 border-brand-navy/5 bg-gray-50/70 px-4 py-3">
                            <div>
                                <Label className="font-bold text-brand-navy">
                                    Lección Activa
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Si está desactivada, los alumnos no podrán verla.
                                </p>
                            </div>
                            <Switch
                                checked={editLessonState.is_active}
                                onCheckedChange={(val) =>
                                    setEditLessonState((prev) => ({
                                        ...prev,
                                        is_active: val,
                                    }))
                                }
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label className="font-bold">Imagen de Portada de la Lección</Label>
                            <p className="text-xs text-muted-foreground">
                                Se muestra como portada principal arriba del contenido cuando la lección no tiene video (ideal para simuladores o exámenes).
                            </p>
                            <div className="flex flex-col gap-3 rounded-2xl border-2 border-dashed border-brand-blue/25 bg-brand-blue/5 p-4">
                                <label className="flex cursor-pointer items-center gap-3 text-xs font-bold text-brand-navy">
                                    <UploadCloud className="h-5 w-5 text-brand-blue" />
                                    <span>
                                        {editLessonState.imageFile
                                            ? editLessonState.imageFile.name
                                            : 'Cambiar o subir portada (JPG, PNG, WEBP)'}
                                    </span>
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] || null;
                                            setEditLessonState((prev) => ({
                                                ...prev,
                                                imageFile: file,
                                                removeImage: false,
                                                imagePreview: file
                                                    ? URL.createObjectURL(file)
                                                    : prev.imagePreview,
                                            }));
                                        }}
                                    />
                                </label>
                                {editLessonState.imagePreview && (
                                    <div className="flex items-center gap-4">
                                        <img
                                            src={editLessonState.imagePreview}
                                            alt="Vista previa de la lección"
                                            className="h-20 w-32 rounded-xl border object-cover"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setEditLessonState((prev) => ({
                                                    ...prev,
                                                    imageFile: null,
                                                    imagePreview: null,
                                                    removeImage: true,
                                                }))
                                            }
                                            className="text-xs text-destructive"
                                        >
                                            <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                            Eliminar portada
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setIsEditLessonModalOpen(false)}
                                className="h-12 text-[10px] font-black tracking-widest uppercase"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={editLessonState.processing}
                                className="h-12 rounded-xl bg-brand-blue px-8 font-bold tracking-widest uppercase shadow-lg shadow-brand-blue/20"
                            >
                                {editLessonState.processing
                                    ? 'Actualizando...'
                                    : 'Guardar Lección'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Confirm Delete Dialog */}
            <Dialog
                open={confirmDelete !== null}
                onOpenChange={(open) => !open && setConfirmDelete(null)}
            >
                <DialogContent className="max-w-md overflow-hidden rounded-[2.5rem] border-2 p-0 shadow-2xl">
                    <div className="space-y-6 p-8 text-center">
                        <div
                            className={cn(
                                'mx-auto mb-2 flex h-20 w-20 items-center justify-center rounded-3xl',
                                confirmDelete?.hasChildren
                                    ? 'bg-brand-blue/10 text-brand-blue'
                                    : 'bg-brand-coral/10 text-brand-coral',
                            )}
                        >
                            {confirmDelete?.hasChildren ? (
                                <ShieldAlert className="h-10 w-10" />
                            ) : (
                                <Trash2 className="h-10 w-10" />
                            )}
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-2xl font-black tracking-tight text-brand-navy uppercase">
                                {confirmDelete?.hasChildren
                                    ? 'Contenido Protegido'
                                    : '¿Deseas Eliminarlo?'}
                            </h3>
                            <div className="px-4 text-sm leading-relaxed font-medium text-muted-foreground">
                                {confirmDelete?.hasChildren ? (
                                    <div className="space-y-4">
                                        <p>
                                            No se puede eliminar{' '}
                                            <span className="font-bold text-brand-navy">
                                                "{confirmDelete.title}"
                                            </span>{' '}
                                            para proteger el progreso.
                                        </p>
                                        <div className="grid gap-2 rounded-2xl border border-brand-blue/10 bg-brand-blue/5 p-4">
                                            <p className="mb-1 text-[9px] font-black tracking-widest text-brand-blue/60 uppercase">
                                                Elementos que impiden el borrado:
                                            </p>
                                            {confirmDelete.counts && (
                                                <div className="flex flex-wrap justify-center gap-2">
                                                    {confirmDelete.counts.media > 0 && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-brand-blue/20 bg-white"
                                                        >
                                                            {confirmDelete.counts.media}{' '}
                                                            Recurso(s) Media
                                                        </Badge>
                                                    )}
                                                    {confirmDelete.counts.quizzes > 0 && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-brand-blue/20 bg-white"
                                                        >
                                                            {confirmDelete.counts.quizzes}{' '}
                                                            Examen(es)
                                                        </Badge>
                                                    )}
                                                    {confirmDelete.counts.homework > 0 && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-brand-blue/20 bg-white"
                                                        >
                                                            {confirmDelete.counts.homework}{' '}
                                                            Tarea(s)
                                                        </Badge>
                                                    )}
                                                    {confirmDelete.counts.lessons > 0 && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-brand-blue/20 bg-white"
                                                        >
                                                            {confirmDelete.counts.lessons}{' '}
                                                            Lección(es)
                                                        </Badge>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                        <p className="text-xs italic">
                                            Asegúrate de remover estos elementos antes de
                                            eliminar el contenedor.
                                        </p>
                                    </div>
                                ) : (
                                    <>
                                        Estás por eliminar{' '}
                                        <span className="font-bold text-brand-navy">
                                            "{confirmDelete?.title}"
                                        </span>
                                        . Esta acción es definitiva y no podrá recuperarse en
                                        el futuro.
                                    </>
                                )}
                            </div>
                        </div>

                        <div className="grid gap-2 px-4 pb-4">
                            {confirmDelete?.hasChildren ? (
                                <Button
                                    onClick={() => setConfirmDelete(null)}
                                    className="h-14 w-full rounded-2xl bg-brand-navy text-[10px] font-black tracking-widest uppercase hover:bg-brand-navy/90"
                                >
                                    Entendido, lo revisaré
                                </Button>
                            ) : (
                                <>
                                    <Button
                                        disabled={deletingInFlight}
                                        onClick={handleExecuteConfirmDelete}
                                        className="h-14 w-full rounded-2xl bg-brand-coral text-[10px] font-black tracking-widest uppercase shadow-lg shadow-brand-coral/20 hover:bg-red-600"
                                    >
                                        {deletingInFlight ? 'Eliminando...' : 'Sí, borrar permanentemente'}
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        onClick={() => setConfirmDelete(null)}
                                        className="h-12 w-full text-[10px] font-black tracking-widest text-muted-foreground uppercase"
                                    >
                                        No, mantenerlo por ahora
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Modal for Media Resource (with chunked MP4 upload & file uploads for image/PDF) */}
            <Dialog
                open={isMediaModalOpen}
                onOpenChange={(open) => {
                    setIsMediaModalOpen(open);
                    if (!open) {
                        resetMediaModalState();
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto rounded-[2.5rem] border-2 shadow-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-3 font-black tracking-tight uppercase">
                            <Video className="h-6 w-6 text-brand-blue" />
                            Agregar Recurso Multimedia
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleAddMedia} className="space-y-5 py-4">
                        <div className="grid gap-2">
                            <Label className="font-bold">Tipo de Recurso</Label>
                            <Select
                                value={mediaForm.data.file_type}
                                onValueChange={(val) => {
                                    mediaForm.setData((prev) => ({
                                        ...prev,
                                        file_type: val,
                                        file_path: '',
                                    }));
                                    setMediaFile(null);
                                    setMediaImagePreview(null);
                                    setChunkProgress(0);
                                }}
                            >
                                <SelectTrigger className="h-12 rounded-xl border-2 bg-white font-bold">
                                    <SelectValue placeholder="Seleccionar Tipo" />
                                </SelectTrigger>
                                <SelectContent className="rounded-2xl border-2">
                                    <SelectItem value="video" className="py-3 font-bold">
                                        <div className="flex items-center gap-2">
                                            <Video className="h-4 w-4" /> Video (MP4 o
                                            YouTube/Vimeo)
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="image" className="py-3 font-bold">
                                        <div className="flex items-center gap-2">
                                            <ImageIcon className="h-4 w-4" /> Imagen
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="document" className="py-3 font-bold">
                                        <div className="flex items-center gap-2">
                                            <FileIcon className="h-4 w-4" /> Documento (PDF)
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="link" className="py-3 font-bold">
                                        <div className="flex items-center gap-2">
                                            <LinkIcon className="h-4 w-4" /> Enlace Externo
                                        </div>
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {mediaForm.data.file_type === 'video' && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-2 gap-2 rounded-2xl bg-gray-100 p-1">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setVideoSourceMode('file');
                                            mediaForm.setData('file_path', '');
                                        }}
                                        className={cn(
                                            'rounded-xl py-2 text-xs font-bold transition-all',
                                            videoSourceMode === 'file'
                                                ? 'bg-white text-brand-navy shadow-sm'
                                                : 'text-muted-foreground hover:text-brand-navy',
                                        )}
                                    >
                                        Subir Archivo MP4
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setVideoSourceMode('url');
                                            mediaForm.setData('file_path', '');
                                            setChunkProgress(0);
                                        }}
                                        className={cn(
                                            'rounded-xl py-2 text-xs font-bold transition-all',
                                            videoSourceMode === 'url'
                                                ? 'bg-white text-brand-navy shadow-sm'
                                                : 'text-muted-foreground hover:text-brand-navy',
                                        )}
                                    >
                                        Enlace YouTube / Vimeo
                                    </button>
                                </div>

                                {videoSourceMode === 'file' ? (
                                    <div className="space-y-2 rounded-2xl border-2 border-dashed border-brand-blue/30 bg-brand-blue/5 p-4">
                                        <Label className="flex items-center gap-2 text-xs font-black tracking-wider text-brand-navy uppercase">
                                            <UploadCloud className="h-4 w-4 text-brand-blue" />
                                            Subir Video MP4 por Fragmentos
                                        </Label>
                                        <Input
                                            type="file"
                                            accept=".mp4,video/mp4"
                                            disabled={chunkUploading}
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];

                                                if (f) {
                                                    handleChunkVideoUpload(f);
                                                }
                                            }}
                                            className="rounded-xl bg-white"
                                        />
                                        {(chunkUploading || chunkProgress > 0 || chunkStatusText) && (
                                            <div className="space-y-1.5">
                                                {chunkFileInfo && (
                                                    <div className="text-[11px] font-medium text-brand-navy/70">
                                                        {chunkFileInfo.name} ({chunkFileInfo.sizeMb} MB)
                                                    </div>
                                                )}
                                                <div className="flex items-center justify-between gap-2 text-[11px] font-bold text-brand-blue">
                                                    <span>
                                                        {chunkStatusText ||
                                                            (chunkUploading
                                                                ? 'Subiendo fragmentos...'
                                                                : `Listo: ${mediaForm.data.file_path}`)}
                                                    </span>
                                                    <span>{chunkProgress}%</span>
                                                </div>
                                                <div className="h-2 w-full overflow-hidden rounded-full bg-white">
                                                    <div
                                                        className="h-full bg-brand-blue transition-all"
                                                        style={{ width: `${chunkProgress}%` }}
                                                    />
                                                </div>
                                                {chunkUploading && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={handleCancelChunkUpload}
                                                        className="h-7 px-2 text-[11px] text-destructive hover:bg-destructive/10"
                                                    >
                                                        Cancelar carga
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                ) : (
                                    <div className="grid gap-2">
                                        <Label className="font-bold">
                                            URL del Video (YouTube / Vimeo)
                                        </Label>
                                        <Input
                                            value={mediaForm.data.file_path}
                                            onChange={(e) =>
                                                mediaForm.setData('file_path', e.target.value)
                                            }
                                            placeholder="https://youtube.com/watch?v=..."
                                            className="h-12 rounded-xl border-2"
                                        />
                                    </div>
                                )}
                            </div>
                        )}

                        {mediaForm.data.file_type === 'image' && (
                            <div className="space-y-3">
                                <Label className="font-bold">
                                    Archivo de Imagen (JPG, PNG, WEBP, GIF)
                                </Label>
                                <div className="flex flex-col gap-3 rounded-2xl border-2 border-dashed border-brand-blue/30 bg-brand-blue/5 p-4">
                                    <label className="flex cursor-pointer items-center gap-3 text-xs font-bold text-brand-navy">
                                        <UploadCloud className="h-5 w-5 text-brand-blue" />
                                        <span>
                                            {mediaFile
                                                ? mediaFile.name
                                                : 'Seleccionar imagen desde tu equipo'}
                                        </span>
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp,image/gif"
                                            className="hidden"
                                            onChange={(e) => {
                                                const f = e.target.files?.[0] || null;
                                                setMediaFile(f);
                                                setMediaImagePreview(
                                                    f ? URL.createObjectURL(f) : null,
                                                );
                                            }}
                                        />
                                    </label>
                                    {mediaImagePreview && (
                                        <div className="flex items-center gap-4">
                                            <img
                                                src={mediaImagePreview}
                                                alt="Vista previa"
                                                className="h-24 w-24 rounded-xl border object-cover"
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setMediaFile(null);
                                                    setMediaImagePreview(null);
                                                }}
                                                className="text-xs text-destructive"
                                            >
                                                <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                                Quitar
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {mediaForm.data.file_type === 'document' && (
                            <div className="space-y-3">
                                <Label className="font-bold">
                                    Documento PDF (máx. 150 MB)
                                </Label>
                                <div className="flex flex-col gap-2 rounded-2xl border-2 border-dashed border-brand-blue/30 bg-brand-blue/5 p-4">
                                    <label className="flex cursor-pointer items-center gap-3 text-xs font-bold text-brand-navy">
                                        <UploadCloud className="h-5 w-5 text-brand-blue" />
                                        <span>
                                            {mediaFile
                                                ? `${mediaFile.name} (${(mediaFile.size / (1024 * 1024)).toFixed(2)} MB)`
                                                : 'Seleccionar archivo PDF desde tu equipo'}
                                        </span>
                                        <input
                                            type="file"
                                            accept=".pdf,application/pdf"
                                            className="hidden"
                                            onChange={(e) => {
                                                const f = e.target.files?.[0] || null;
                                                if (f && f.size > MAX_PDF_BYTES) {
                                                    setToast({
                                                        message: 'El archivo PDF supera el límite de 150 MB.',
                                                        type: 'error',
                                                    });
                                                    e.target.value = '';
                                                    setMediaFile(null);
                                                    return;
                                                }
                                                setMediaFile(f);
                                            }}
                                        />
                                    </label>
                                </div>
                            </div>
                        )}

                        {mediaForm.data.file_type === 'link' && (
                            <div className="grid gap-2">
                                <Label className="font-bold">URL del Enlace Externo</Label>
                                <Input
                                    value={mediaForm.data.file_path}
                                    onChange={(e) =>
                                        mediaForm.setData('file_path', e.target.value)
                                    }
                                    placeholder="https://..."
                                    className="h-12 rounded-xl border-2"
                                />
                            </div>
                        )}

                        {(mediaForm.data.file_type === 'image' ||
                            mediaForm.data.file_type === 'document') && (
                            <div className="flex items-center gap-3">
                                <Switch
                                    checked={mediaForm.data.is_downloadable}
                                    onCheckedChange={(val) =>
                                        mediaForm.setData('is_downloadable', val)
                                    }
                                />
                                <Label className="text-sm font-bold">
                                    Permitir descarga
                                </Label>
                            </div>
                        )}

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setIsMediaModalOpen(false);
                                    resetMediaModalState();
                                }}
                                className="h-12 font-bold"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    mediaForm.processing ||
                                    mediaSubmitting ||
                                    chunkUploading ||
                                    ((mediaForm.data.file_type === 'image' ||
                                        mediaForm.data.file_type === 'document') &&
                                        !mediaFile) ||
                                    ((mediaForm.data.file_type === 'video' ||
                                        mediaForm.data.file_type === 'link') &&
                                        !mediaForm.data.file_path)
                                }
                                className="h-12 rounded-xl bg-brand-blue px-10 font-black tracking-widest uppercase shadow-lg shadow-brand-blue/20"
                            >
                                {mediaSubmitting ? 'Subiendo...' : 'Agregar Recurso'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Import Modal */}
            <Dialog open={isImportModalOpen} onOpenChange={setIsImportModalOpen}>
                <DialogContent className="overflow-hidden rounded-[2rem] border-0 p-0 shadow-2xl sm:max-w-[425px]">
                    <div className="relative flex flex-col gap-2 overflow-hidden bg-brand-navy p-6">
                        <div className="absolute top-0 right-0 p-4 opacity-10">
                            <FileText className="h-24 w-24" />
                        </div>
                        <DialogTitle className="relative z-10 text-2xl font-black tracking-tight text-white uppercase">
                            Importar Preguntas
                        </DialogTitle>
                    </div>
                    <div className="w-full p-4 sm:p-6 lg:p-8">
                        <div className="mb-6 rounded-xl border border-gray-100 bg-gray-50 p-4 text-sm text-gray-500">
                            <p className="mb-2">
                                <strong>Formato Sapius Legacy (Excel/CSV)</strong>
                            </p>
                            <p>
                                El archivo debe contener en la fila 1 la cabecera:{' '}
                                <code className="rounded bg-gray-200 px-1 py-0.5 text-xs">
                                    slug | pregunta | retro | r1 | r2 | r3 | r4 | ... | correcta
                                    | score | imagen
                                </code>
                            </p>
                        </div>
                        <form onSubmit={handleImportSubmit} className="space-y-6">
                            <div className="space-y-2">
                                <Label className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                    Archivo Excel (.xlsx, .csv)
                                </Label>
                                <Input
                                    type="file"
                                    accept=".xlsx, .xls, .csv"
                                    onChange={(e) =>
                                        importForm.setData(
                                            'file',
                                            e.target.files?.[0] || null,
                                        )
                                    }
                                    className="h-12 rounded-xl border-gray-100 font-bold file:mr-4 file:h-12 file:rounded-xl file:border-0 file:bg-brand-blue/10 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-brand-blue hover:file:bg-brand-blue/20"
                                />
                                {importForm.errors.file && (
                                    <p className="text-xs text-red-500">
                                        {importForm.errors.file}
                                    </p>
                                )}
                            </div>
                            <DialogFooter className="gap-2 sm:gap-0">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => setIsImportModalOpen(false)}
                                    className="h-12 text-[10px] font-black tracking-widest uppercase"
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        importForm.processing || !importForm.data.file
                                    }
                                    className="h-12 rounded-xl bg-brand-blue px-8 text-[10px] font-black tracking-widest text-white uppercase shadow-lg shadow-brand-blue/20 hover:bg-brand-blue/90"
                                >
                                    Subir e Importar
                                </Button>
                            </DialogFooter>
                        </form>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Create / Edit Question Modal */}
            <Dialog open={isQuestionModalOpen} onOpenChange={setIsQuestionModalOpen}>
                <DialogContent className="sm:max-w-3xl overflow-hidden rounded-[2.5rem] border-2 p-0 shadow-2xl">
                    <div className="flex items-center justify-between bg-brand-navy p-8 text-white">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-3 font-black tracking-tight uppercase">
                                <HelpCircle className="h-6 w-6 text-brand-coral" />
                                {editingQuestion
                                    ? `Editar Pregunta #${editingQuestion.id}`
                                    : 'Nueva Pregunta (Opción Múltiple)'}
                            </DialogTitle>
                        </DialogHeader>
                        <Badge className="h-8 rounded-xl bg-brand-coral px-4 text-[10px] font-black tracking-widest text-white uppercase">
                            {questionFormState.answers.length} Respuestas
                        </Badge>
                    </div>
                    <form
                        onSubmit={handleSaveQuestion}
                        className="max-h-[70vh] space-y-5 overflow-y-auto p-8"
                    >
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                    Slug / Identificador (Opcional)
                                </Label>
                                <Input
                                    value={questionFormState.slug}
                                    onChange={(e) =>
                                        setQuestionFormState({
                                            ...questionFormState,
                                            slug: e.target.value,
                                        })
                                    }
                                    placeholder="ej. cardio-pregunta-01"
                                    className="h-11 rounded-xl border-2 font-mono text-xs"
                                />
                            </div>
                            <div className="space-y-2">
                                <Label className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                    Puntaje (Decimales permitidos)
                                </Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0}
                                    required
                                    value={questionFormState.points}
                                    onChange={(e) =>
                                        setQuestionFormState({
                                            ...questionFormState,
                                            points: e.target.value,
                                        })
                                    }
                                    className="h-11 rounded-xl border-2 font-bold"
                                />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                Texto de la Pregunta *
                            </Label>
                            <RichTextEditor
                                variant="full"
                                minHeightClassName="min-h-[130px]"
                                content={questionFormState.text}
                                onChange={(val) =>
                                    setQuestionFormState({
                                        ...questionFormState,
                                        text: val,
                                    })
                                }
                                imageUploadUrl={`${prefix}/editor/upload-image`}
                                imageUploadExtraData={{ course_id: course.id }}
                                placeholder="Escribe el planteamiento de la pregunta..."
                            />
                        </div>

                        <div className="space-y-2">
                            <Label className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                Retroalimentación / Explicación Pedagógica
                            </Label>
                            <RichTextEditor
                                variant="full"
                                minHeightClassName="min-h-[110px]"
                                content={questionFormState.explanation}
                                onChange={(val) =>
                                    setQuestionFormState({
                                        ...questionFormState,
                                        explanation: normalizeOptionalRichHtml(val),
                                    })
                                }
                                imageUploadUrl={`${prefix}/editor/upload-image`}
                                imageUploadExtraData={{ course_id: course.id }}
                                placeholder="Ej: La respuesta es correcta debido al principio de..."
                            />
                        </div>

                        <div className="space-y-2">
                            <Label className="text-[10px] font-black tracking-widest text-brand-navy/60 uppercase">
                                Imagen de Apoyo (Opcional)
                            </Label>
                            <Input
                                type="file"
                                accept="image/*"
                                onChange={(e) => {
                                    const file = e.target.files?.[0] || null;
                                    setQuestionImageFile(file);

                                    if (file) {
                                        setQuestionImagePreview(URL.createObjectURL(file));
                                    }
                                }}
                                className="rounded-xl border-2"
                            />
                            {questionImagePreview && (
                                <img
                                    src={questionImagePreview}
                                    alt="Vista previa de pregunta"
                                    className="mt-2 max-h-40 rounded-xl border object-contain"
                                />
                            )}
                        </div>

                        <div className="space-y-4">
                            <Label className="text-[10px] font-black tracking-widest text-brand-blue uppercase">
                                Opciones de Respuesta
                            </Label>
                            {questionFormState.answers.map((a, idx) => (
                                <div
                                    key={idx}
                                    className={cn(
                                        'space-y-2 rounded-2xl border-2 p-3 transition-colors',
                                        a.is_correct
                                            ? 'border-green-300 bg-green-50/20'
                                            : 'border-neutral-200/80 bg-white',
                                    )}
                                >
                                    <div className="flex items-start gap-3">
                                        <div
                                            className={cn(
                                                'mt-1 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-black',
                                                a.is_correct
                                                    ? 'bg-green-600 text-white'
                                                    : 'bg-gray-100 text-gray-500',
                                            )}
                                        >
                                            {String.fromCharCode(65 + idx)}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <RichTextEditor
                                                variant="compact"
                                                content={a.text}
                                                onChange={(val) => {
                                                    const newAnswers = [
                                                        ...questionFormState.answers,
                                                    ];
                                                    newAnswers[idx] = {
                                                        ...newAnswers[idx],
                                                        text: val,
                                                    };
                                                    setQuestionFormState({
                                                        ...questionFormState,
                                                        answers: newAnswers,
                                                    });
                                                }}
                                                placeholder={`Texto de la opción ${String.fromCharCode(65 + idx)}`}
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant={a.is_correct ? 'default' : 'outline'}
                                            onClick={() => {
                                                const newAnswers =
                                                    questionFormState.answers.map(
                                                        (ans, i) => ({
                                                            ...ans,
                                                            is_correct: i === idx,
                                                        }),
                                                    );
                                                setQuestionFormState({
                                                    ...questionFormState,
                                                    answers: newAnswers,
                                                });
                                            }}
                                            className={cn(
                                                'mt-1 h-10 w-24 shrink-0 rounded-xl text-[9px] font-black tracking-widest uppercase transition-all',
                                                a.is_correct
                                                    ? 'bg-green-600 shadow-lg shadow-green-600/20 hover:bg-green-700'
                                                    : 'border-2 text-gray-400 hover:bg-gray-50',
                                            )}
                                        >
                                            {a.is_correct ? 'Correcta' : 'Marcar'}
                                        </Button>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3 pl-10">
                                        <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-dashed border-neutral-300 px-2.5 py-1 text-[11px] font-medium text-neutral-600 hover:bg-neutral-50">
                                            <ImageIcon className="h-3.5 w-3.5 text-brand-blue" />
                                            <span>
                                                {answerImagePreviews[idx]
                                                    ? 'Cambiar imagen de opción'
                                                    : 'Adjuntar imagen (opcional)'}
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                className="hidden"
                                                onChange={(e) => {
                                                    const file =
                                                        e.target.files?.[0] ||
                                                        null;
                                                    setAnswerImageFiles((prev) => ({
                                                        ...prev,
                                                        [idx]: file,
                                                    }));

                                                    if (file) {
                                                        setAnswerImagePreviews(
                                                            (prev) => ({
                                                                ...prev,
                                                                [idx]: URL.createObjectURL(
                                                                    file,
                                                                ),
                                                            }),
                                                        );
                                                    }
                                                }}
                                            />
                                        </label>
                                        {answerImagePreviews[idx] && (
                                            <img
                                                src={answerImagePreviews[idx]!}
                                                alt={`Vista previa opción ${String.fromCharCode(65 + idx)}`}
                                                className="max-h-16 rounded-lg border object-contain"
                                            />
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <DialogFooter className="border-t pt-6">
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setIsQuestionModalOpen(false)}
                                className="h-12 text-[10px] font-black tracking-widest uppercase"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={questionSaving}
                                className="h-12 rounded-2xl bg-brand-blue px-12 font-black tracking-widest uppercase shadow-xl shadow-brand-blue/30"
                            >
                                {questionSaving
                                    ? 'Guardando...'
                                    : editingQuestion
                                      ? 'Actualizar Pregunta'
                                      : 'Guardar Pregunta'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Global Scheduling Modal */}
            <ContentSchedulingModal
                isOpen={isSchedulingModalOpen}
                onClose={() => setIsSchedulingModalOpen(false)}
                title={schedulingTarget?.title || 'Contenido'}
                type={schedulingType}
                data={{
                    is_scheduled: schedulingTarget?.is_scheduled || false,
                    available_at: schedulingTarget?.available_at || null,
                    expires_at: schedulingTarget?.expires_at || null,
                }}
                onSave={handleSaveScheduling}
            />

            {/* Preview Modal */}
            <Dialog open={isPreviewModalOpen} onOpenChange={setIsPreviewModalOpen}>
                <DialogContent className="max-h-[90vh] max-w-4xl overflow-y-auto rounded-[2.5rem] border-2 p-0 shadow-2xl">
                    <div className="sticky top-0 z-20 flex items-center justify-between bg-brand-navy p-6 text-white">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-3 text-lg font-black tracking-tight">
                                <Eye className="h-5 w-5 text-brand-blue" />
                                Vista Previa de Alumno: {formatLessonTitle(activeLesson?.title)}
                            </DialogTitle>
                        </DialogHeader>
                        <Badge className="border border-brand-blue/40 bg-brand-blue/20 px-3 py-1 text-[9px] font-black tracking-widest text-brand-blue uppercase">
                            Simulación Alumno
                        </Badge>
                    </div>

                    <div className="space-y-6 p-8">
                        {activeLesson?.media &&
                        activeLesson.media.find(
                            (m) =>
                                m.file_type === 'video' ||
                                m.tipo === 'video' ||
                                m.tipo === 'videoext',
                        ) ? (
                            (() => {
                                const vMedia = activeLesson.media.find(
                                    (m) =>
                                        m.file_type === 'video' ||
                                        m.tipo === 'video' ||
                                        m.tipo === 'videoext',
                                );
                                const videoPath =
                                    vMedia?.file_path || vMedia?.ruta || vMedia?.url || '';
                                const isHttp = videoPath.includes('http');

                                return (
                                    <div className="aspect-video w-full overflow-hidden rounded-2xl border border-neutral-800 bg-black shadow-lg">
                                        {isHttp ? (
                                            <iframe
                                                src={getEmbedVideoUrl(videoPath)}
                                                title={vMedia?.title || activeLesson.title}
                                                className="h-full w-full border-0"
                                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                                allowFullScreen
                                            />
                                        ) : (
                                            <video
                                                controls
                                                className="h-full w-full object-cover"
                                                src={
                                                    videoPath
                                                        ? `/alumno/medias/stream/${videoPath}`
                                                        : ''
                                                }
                                            >
                                                Tu navegador no soporta el formato de video.
                                            </video>
                                        )}
                                    </div>
                                );
                            })()
                        ) : activeNode?.image ? (
                            <div className="w-full overflow-hidden rounded-2xl border border-neutral-200 bg-neutral-950/5 shadow-sm">
                                <img
                                    src={resolveModuleImageUrl(activeNode.image) || ''}
                                    alt={activeNode.title}
                                    className="max-h-[420px] w-full object-cover"
                                />
                            </div>
                        ) : (
                            <div className="flex aspect-video w-full flex-col items-center justify-center rounded-2xl bg-gradient-to-br from-brand-navy to-brand-navy/80 p-6 text-center text-white">
                                <BookOpen className="mb-3 h-12 w-12 text-brand-blue/60" />
                                <h3 className="text-xl font-bold">{activeNode?.title}</h3>
                                <p className="mt-1 text-xs text-white/60">
                                    Esta lección no contiene video principal.
                                </p>
                            </div>
                        )}

                        {activeLesson?.media && activeLesson.media.length > 0 && (
                            <div className="space-y-3 pt-2">
                                <h4 className="text-xs font-black tracking-widest text-brand-navy/60 uppercase">
                                    Recursos de la Lección
                                </h4>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    {activeLesson.media.map((m) => (
                                        <div
                                            key={m.id}
                                            className="flex items-center gap-3 rounded-xl border bg-gray-50/50 p-3"
                                        >
                                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-blue/10 text-xs font-bold text-brand-blue">
                                                {m.file_type === 'video' ? (
                                                    <Play className="h-4 w-4" />
                                                ) : (
                                                    <FileText className="h-4 w-4" />
                                                )}
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-xs font-bold text-brand-navy">
                                                    {m.title}
                                                </p>
                                                <p className="truncate text-[10px] text-muted-foreground">
                                                    {m.file_path || m.ruta}
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="space-y-3 border-t pt-4">
                            <h4 className="text-xs font-black tracking-widest text-brand-navy/60 uppercase">
                                Contenido Teórico
                            </h4>
                            <div className="prose prose-sm min-h-[120px] max-w-none rounded-2xl border border-gray-100 bg-gray-50 p-6">
                                {activeLesson?.content ? (
                                    <MathHtml html={activeLesson.content} />
                                ) : (
                                    <p className="text-xs text-muted-foreground italic">
                                        Sin contenido teórico registrado.
                                    </p>
                                )}
                            </div>
                        </div>

                        {activeQuiz && (
                            <div className="flex items-center justify-between rounded-2xl border border-amber-200 bg-amber-50 p-4">
                                <div className="flex items-center gap-3">
                                    <HelpCircle className="h-6 w-6 text-amber-600" />
                                    <div>
                                        <p className="text-sm font-bold text-amber-900">
                                            {activeQuiz.title || 'Evaluación'}
                                        </p>
                                        <p className="text-xs text-amber-700">
                                            {activeQuiz.questions?.length ?? 0} preguntas
                                            configuradas
                                        </p>
                                    </div>
                                </div>
                                <Badge className="bg-amber-600 text-[9px] font-black text-white uppercase">
                                    {activeQuiz.type || 'Examen'}
                                </Badge>
                            </div>
                        )}
                    </div>

                    <DialogFooter className="border-t bg-gray-50 p-6">
                        <Button
                            onClick={() => setIsPreviewModalOpen(false)}
                            className="rounded-xl bg-brand-navy px-8 text-[10px] font-black tracking-widest uppercase"
                        >
                            Cerrar Vista Previa
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Video Player Modal */}
            <Dialog
                open={previewVideoUrl !== null}
                onOpenChange={(open) => !open && setPreviewVideoUrl(null)}
            >
                <DialogContent className="max-w-3xl overflow-hidden rounded-[2.5rem] border-2 bg-black p-0 shadow-2xl">
                    <div className="flex items-center justify-between bg-neutral-900 p-4 text-white">
                        <span className="text-xs font-black tracking-widest text-neutral-400 uppercase">
                            Reproductor Multimedia
                        </span>
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => setPreviewVideoUrl(null)}
                            className="h-8 rounded-lg px-3 text-xs text-white hover:bg-white/10"
                        >
                            Cerrar
                        </Button>
                    </div>
                    <div className="aspect-video w-full bg-black">
                        {previewVideoUrl && previewVideoUrl.includes('http') ? (
                            <iframe
                                src={getEmbedVideoUrl(previewVideoUrl)}
                                title="Reproductor de Video"
                                className="h-full w-full border-0"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowFullScreen
                            />
                        ) : previewVideoUrl ? (
                            <video controls autoPlay className="h-full w-full object-cover">
                                <source
                                    src={
                                        previewVideoUrl.startsWith('/')
                                            ? previewVideoUrl
                                            : `/alumno/medias/stream/${previewVideoUrl}`
                                    }
                                />
                                Tu navegador no soporta el video.
                            </video>
                        ) : null}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}

Builder.layout = (page: ReactElement<{ routePrefix?: string }>) => {
    const prefix = normalizeRoutePrefix(page.props?.routePrefix);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Cursos', href: `${prefix}/cursos` },
                { title: 'Constructor', href: '#' },
            ]}
        >
            {page}
        </AppLayout>
    );
};
