import React, { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, FileText, CheckCircle2, XCircle, Layers, Download, Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { toast } from 'sonner';

interface Lesson {
    id: number;
    title: string;
    homework_title?: string | null;
    homework_points?: number | null;
}

interface Module {
    id: number;
    title: string;
    lessons: Lesson[];
}

interface Props {
    cohort: {
        id: number;
        internal_id: string;
        course_title: string;
    };
    student: {
        id: number;
        name: string;
        email: string;
    };
    modules: Module[];
    homeworks: Record<string, {
        id: number;
        is_late: number;
        created_at: string;
        score?: number | null;
        teacher_feedback?: string | null;
        has_file?: boolean;
    }>;
    unlocks: Record<string, { id: number; until_date: string | null }>;
}

export default function HomeworkTracking({ cohort, student, modules, homeworks, unlocks }: Props) {
    const [gradingState, setGradingState] = useState<Record<number, { score: string; feedback: string; saving?: boolean }>>({});

    const handleSaveGrade = (homeworkId: number, currentScore: number | null | undefined, currentFeedback: string | null | undefined) => {
        const entry = gradingState[homeworkId] ?? {
            score: currentScore !== null && currentScore !== undefined ? String(currentScore) : '',
            feedback: currentFeedback ?? '',
        };
        setGradingState((prev) => ({ ...prev, [homeworkId]: { ...entry, saving: true } }));
        router.post(
            `/admin/homework/${homeworkId}/grade`,
            {
                score: entry.score === '' ? null : Number(entry.score),
                teacher_feedback: entry.feedback || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Calificación de tarea guardada'),
                onError: () => toast.error('No se pudo guardar la calificación'),
                onFinish: () =>
                    setGradingState((prev) => ({
                        ...prev,
                        [homeworkId]: { ...(prev[homeworkId] ?? entry), saving: false },
                    })),
            },
        );
    };
    let totalLessonsWithHomework = 0;
    let submittedCount = 0;

    modules.forEach((mod) => {
        mod.lessons.forEach((l) => {
            totalLessonsWithHomework++;
            if (homeworks[l.id]) submittedCount++;
        });
    });

    const completionPercent = totalLessonsWithHomework > 0 
        ? Math.round((submittedCount / totalLessonsWithHomework) * 100) 
        : 0;

    return (
        <>
            <Head title={`Seguimiento de Tareas - ${student.name}`} />

            <div className="w-full p-6 space-y-6">
                {/* Header */}
                <div className="flex items-center gap-4">
                    <Link
                        href={`/admin/curso/${cohort.id}`}
                        className="inline-flex size-10 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground transition-colors"
                    >
                        <ChevronLeft className="size-5" />
                    </Link>
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="rounded-md bg-brand-blue/10 px-2.5 py-0.5 text-xs font-semibold text-brand-blue">
                                {cohort.internal_id}
                            </span>
                            <span className="text-xs text-muted-foreground">{cohort.course_title}</span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-foreground">
                            Seguimiento de Tareas: {student.name}
                        </h1>
                        <p className="text-xs text-muted-foreground">{student.email}</p>
                    </div>
                </div>

                {/* Resumen de entregas */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Progreso de Entregas</p>
                        <p className="text-2xl font-bold text-foreground mt-1">
                            {submittedCount} de {totalLessonsWithHomework} tareas entregadas ({completionPercent}%)
                        </p>
                    </div>
                    <div className="w-full sm:w-48 bg-muted rounded-full h-3 overflow-hidden">
                        <div 
                            className="bg-green-500 h-full rounded-full transition-all duration-500" 
                            style={{ width: `${completionPercent}%` }}
                        />
                    </div>
                </div>

                {/* Listado por Módulos y Clases */}
                <div className="space-y-4">
                    {modules.map((modulo) => (
                        <div key={modulo.id} className="rounded-xl border border-border bg-card overflow-hidden shadow-sm">
                            <div className="bg-muted/40 p-4 border-b border-border flex items-center justify-between">
                                <div className="flex items-center gap-2.5">
                                    <Layers className="size-4 text-brand-blue" />
                                    <h3 className="font-bold text-sm text-foreground">{modulo.title}</h3>
                                </div>
                                <span className="text-xs text-muted-foreground font-medium">
                                    {modulo.lessons.length} lecciones
                                </span>
                            </div>

                            <div className="divide-y divide-border">
                                {modulo.lessons.length === 0 ? (
                                    <p className="p-4 text-xs text-muted-foreground">Sin lecciones en este módulo.</p>
                                ) : (
                                    modulo.lessons.map((lesson) => {
                                        const hw = homeworks[lesson.id];
                                        const unlock = unlocks[lesson.id];
                                        return (
                                            <div key={lesson.id} className="p-4 flex items-center justify-between hover:bg-muted/20 transition-colors">
                                                <div className="flex items-center gap-3">
                                                    <FileText className="size-4 text-muted-foreground" />
                                                    <div>
                                                        <p className="font-medium text-xs text-foreground">{lesson.title}</p>
                                                        {unlock && (
                                                            <p className="text-[11px] text-amber-600 font-medium mt-0.5">
                                                                🔓 Desbloqueo manual activo
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="flex flex-wrap items-center gap-2">
                                                    {hw ? (
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <span className="inline-flex items-center gap-1 rounded-full bg-green-500/10 px-2.5 py-1 text-xs font-semibold text-green-700">
                                                                <CheckCircle2 className="size-3.5" />
                                                                Entregada
                                                            </span>
                                                            {hw.is_late === 1 && (
                                                                <span className="rounded-full bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-700">
                                                                    Fuera de tiempo
                                                                </span>
                                                            )}
                                                            {hw.has_file && (
                                                                <a
                                                                    href={`/admin/homework/${hw.id}/download`}
                                                                    className="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground hover:bg-muted"
                                                                >
                                                                    <Download className="size-3.5" />
                                                                    Archivo
                                                                </a>
                                                            )}
                                                            {lesson.homework_points !== null && lesson.homework_points !== undefined && lesson.homework_points > 0 && (
                                                                <div className="flex items-center gap-1.5 rounded-lg border border-border bg-muted/30 px-2 py-1">
                                                                    <Input
                                                                        type="number"
                                                                        min={0}
                                                                        max={lesson.homework_points}
                                                                        step="0.5"
                                                                        className="h-7 w-16 text-xs"
                                                                        placeholder="Pts"
                                                                        value={gradingState[hw.id]?.score ?? (hw.score !== null && hw.score !== undefined ? String(hw.score) : '')}
                                                                        onChange={(e) =>
                                                                            setGradingState((prev) => ({
                                                                                ...prev,
                                                                                [hw.id]: {
                                                                                    score: e.target.value,
                                                                                    feedback: prev[hw.id]?.feedback ?? (hw.teacher_feedback ?? ''),
                                                                                },
                                                                            }))
                                                                        }
                                                                    />
                                                                    <span className="text-[11px] text-muted-foreground">/ {lesson.homework_points}</span>
                                                                    <Input
                                                                        type="text"
                                                                        className="h-7 w-36 text-xs"
                                                                        placeholder="Comentario (opcional)"
                                                                        value={gradingState[hw.id]?.feedback ?? (hw.teacher_feedback ?? '')}
                                                                        onChange={(e) =>
                                                                            setGradingState((prev) => ({
                                                                                ...prev,
                                                                                [hw.id]: {
                                                                                    score: prev[hw.id]?.score ?? (hw.score !== null && hw.score !== undefined ? String(hw.score) : ''),
                                                                                    feedback: e.target.value,
                                                                                },
                                                                            }))
                                                                        }
                                                                    />
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        className="h-7 px-2 text-xs"
                                                                        disabled={Boolean(gradingState[hw.id]?.saving)}
                                                                        onClick={() => handleSaveGrade(hw.id, hw.score, hw.teacher_feedback)}
                                                                    >
                                                                        <Save className="size-3 mr-1" />
                                                                        Guardar
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                                                            <XCircle className="size-3.5" />
                                                            Sin entregar
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </>
    );
}

HomeworkTracking.layout = (page: React.ReactNode) => (
    <AppLayout breadcrumbs={[{ title: 'Panel de Control', href: '/admin' }, { title: 'Tareas', href: '#' }]}>
        {page}
    </AppLayout>
);
