import { router } from '@inertiajs/react';
import { AlertTriangle, Loader2, Mail, ShieldAlert, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

export interface UserDeletionSummary {
    user: {
        id: number;
        name: string;
        username: string;
        email: string;
        role: string;
        confirm_token: string;
    };
    counts: {
        enrollments_total: number;
        enrollments_accepted: number;
        exams: number;
        homework: number;
        completed_lessons: number;
        lesson_unlocks: number;
        interactive_pdf_answers: number;
        strikes: number;
        reviews: number;
        notifications: number;
        certificates: number;
        social_accounts: number;
        authored_courses: number;
        assigned_cohorts: number;
        zoom_classes: number;
    };
    files: string[];
    personal_data_fields: string[];
    personal_data_summary: string;
    blocking_reasons: string[];
    can_delete: boolean;
    requires_force_enrollments: boolean;
}

interface PermanentDeleteUserDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    user: {
        id: number;
        name: string;
        username: string;
        email: string;
        role?: string;
    } | null;
    initialSummary?: UserDeletionSummary | null;
}

export default function PermanentDeleteUserDialog({
    open,
    onOpenChange,
    user,
    initialSummary = null,
}: PermanentDeleteUserDialogProps) {
    const [summary, setSummary] = useState<UserDeletionSummary | null>(initialSummary);
    const [loading, setLoading] = useState(false);
    const [fetchError, setFetchError] = useState<string | null>(null);
    const [confirmUsername, setConfirmUsername] = useState('');
    const [forceWithEnrollments, setForceWithEnrollments] = useState(false);
    const [sendConfirmationEmail, setSendConfirmationEmail] = useState(true);
    const [requestDate, setRequestDate] = useState('');
    const [submitting, setSubmitting] = useState(false);

    useEffect(() => {
        if (!open || !user) {
            return;
        }

        setConfirmUsername('');
        setForceWithEnrollments(false);
        setSendConfirmationEmail(true);
        setRequestDate('');
        setFetchError(null);

        if (initialSummary && initialSummary.user.id === user.id) {
            setSummary(initialSummary);
            return;
        }

        setSummary(null);
        setLoading(true);

        fetch(`/admin/users/${user.id}/deletion-summary`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) {
                    throw new Error('No se pudo cargar el diagnóstico de eliminación.');
                }
                return res.json();
            })
            .then((data: UserDeletionSummary) => {
                setSummary(data);
            })
            .catch((err: Error) => {
                setFetchError(err.message || 'Error al consultar dependencias.');
            })
            .finally(() => {
                setLoading(false);
            });
    }, [open, user, initialSummary]);

    if (!user) {
        return null;
    }

    const expectedToken = summary?.user.confirm_token || user.username || user.email;
    const isTokenMatched = confirmUsername.trim() === expectedToken;
    const canSubmit =
        Boolean(summary?.can_delete) &&
        !loading &&
        !submitting &&
        isTokenMatched &&
        (!summary?.requires_force_enrollments || forceWithEnrollments);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!canSubmit) {
            return;
        }

        setSubmitting(true);
        router.delete(`/admin/users/${user.id}/force-delete`, {
            data: {
                confirm_username: confirmUsername.trim(),
                force_with_enrollments: forceWithEnrollments,
                send_confirmation_email: sendConfirmationEmail,
                request_date: requestDate.trim() || null,
            },
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Cuenta eliminada permanentemente.');
                onOpenChange(false);
            },
            onError: (errors) => {
                const firstError =
                    errors.confirm_username ||
                    errors.force_with_enrollments ||
                    errors.user ||
                    'No se pudo eliminar la cuenta.';
                toast.error(firstError);
            },
            onFinish: () => {
                setSubmitting(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[580px] max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-red-600 dark:text-red-400">
                        <Trash2 className="h-5 w-5" />
                        Eliminar Cuenta Permanentemente (ARCO)
                    </DialogTitle>
                    <DialogDescription>
                        Esta acción elimina de forma definitiva al usuario y todos sus datos personales de la base de datos y del almacenamiento. No se puede deshacer.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4 text-sm">
                    <div className="rounded-xl border border-neutral-200 bg-neutral-50 p-3.5 dark:border-neutral-800 dark:bg-neutral-900">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="font-bold text-[#101E33] dark:text-neutral-100">
                                    #{user.id} · {user.name}
                                </p>
                                <p className="text-xs text-neutral-500">
                                    @{user.username || 'sin-usuario'} · {user.email}
                                </p>
                            </div>
                            {user.role && (
                                <Badge variant="outline" className="capitalize text-xs">
                                    {user.role}
                                </Badge>
                            )}
                        </div>
                    </div>

                    {loading && (
                        <div className="flex items-center justify-center gap-2 py-6 text-xs text-neutral-500">
                            <Loader2 className="h-4 w-4 animate-spin" />
                            Analizando dependencias y archivos del usuario...
                        </div>
                    )}

                    {fetchError && (
                        <div className="rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700">
                            {fetchError}
                        </div>
                    )}

                    {summary && (
                        <>
                            {summary.blocking_reasons.length > 0 && (
                                <div className="rounded-xl border border-red-300 bg-red-50 p-3.5 text-xs text-red-800 space-y-1.5 dark:border-red-900/50 dark:bg-red-950/30 dark:text-red-200">
                                    <p className="font-bold flex items-center gap-1.5">
                                        <ShieldAlert className="h-4 w-4 shrink-0" />
                                        No es posible eliminar esta cuenta:
                                    </p>
                                    <ul className="list-disc pl-5 space-y-0.5">
                                        {summary.blocking_reasons.map((reason, idx) => (
                                            <li key={idx}>{reason}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            <div className="rounded-xl border border-neutral-200 p-3.5 space-y-2 dark:border-neutral-800">
                                <p className="text-xs font-semibold text-neutral-700 dark:text-neutral-300">
                                    Datos personales detectados a eliminar:
                                </p>
                                <p className="text-xs text-neutral-600 dark:text-neutral-400">
                                    {summary.personal_data_summary}
                                </p>

                                <div className="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-2 text-xs">
                                    <div className="rounded-lg bg-neutral-50 px-2.5 py-1.5 dark:bg-neutral-900">
                                        Inscripciones: <strong>{summary.counts.enrollments_total}</strong>
                                    </div>
                                    <div className="rounded-lg bg-neutral-50 px-2.5 py-1.5 dark:bg-neutral-900">
                                        Exámenes: <strong>{summary.counts.exams}</strong>
                                    </div>
                                    <div className="rounded-lg bg-neutral-50 px-2.5 py-1.5 dark:bg-neutral-900">
                                        Tareas: <strong>{summary.counts.homework}</strong>
                                    </div>
                                    <div className="rounded-lg bg-neutral-50 px-2.5 py-1.5 dark:bg-neutral-900">
                                        Lecciones: <strong>{summary.counts.completed_lessons}</strong>
                                    </div>
                                    <div className="rounded-lg bg-neutral-50 px-2.5 py-1.5 dark:bg-neutral-900">
                                        Strikes: <strong>{summary.counts.strikes}</strong>
                                    </div>
                                    <div className="rounded-lg bg-neutral-50 px-2.5 py-1.5 dark:bg-neutral-900">
                                        Archivos: <strong>{summary.files.length}</strong>
                                    </div>
                                </div>
                            </div>

                            {summary.can_delete && (
                                <form id="permanent-delete-user-form" onSubmit={handleSubmit} className="space-y-4">
                                    {summary.requires_force_enrollments && (
                                        <div className="rounded-xl border border-red-300 bg-red-50 p-3.5 space-y-2.5 dark:border-red-900/50 dark:bg-red-950/30">
                                            <div className="flex items-start gap-2 text-xs text-red-800 dark:text-red-200">
                                                <AlertTriangle className="h-4 w-4 shrink-0 mt-0.5 text-red-600" />
                                                <p>
                                                    <strong>Atención:</strong> Este usuario tiene{' '}
                                                    <strong>{summary.counts.enrollments_total}</strong>{' '}
                                                    inscripción(es) y{' '}
                                                    <strong>{summary.counts.exams}</strong> examen(es) registrados.
                                                </p>
                                            </div>
                                            <label className="flex items-start gap-2.5 text-xs font-medium text-red-900 dark:text-red-100 cursor-pointer">
                                                <Checkbox
                                                    checked={forceWithEnrollments}
                                                    onCheckedChange={(checked) =>
                                                        setForceWithEnrollments(Boolean(checked))
                                                    }
                                                />
                                                <span>
                                                    Entiendo que este usuario tiene inscripciones/pagos registrados y autorizo eliminarlos permanentemente junto con sus exámenes.
                                                </span>
                                            </label>
                                        </div>
                                    )}

                                    <div className="space-y-3 rounded-xl border border-neutral-200 p-3.5 dark:border-neutral-800">
                                        <label className="flex items-start gap-2.5 text-xs cursor-pointer">
                                            <Checkbox
                                                checked={sendConfirmationEmail}
                                                onCheckedChange={(checked) =>
                                                    setSendConfirmationEmail(Boolean(checked))
                                                }
                                            />
                                            <span className="flex items-center gap-1.5 text-neutral-700 dark:text-neutral-300">
                                                <Mail className="h-3.5 w-3.5 text-blue-600 shrink-0" />
                                                Enviar correo formal de confirmación ARCO a{' '}
                                                <strong>{user.email}</strong> (con copia a{' '}
                                                <code>atencion@sapius.com.mx</code>)
                                            </span>
                                        </label>

                                        {sendConfirmationEmail && (
                                            <div className="space-y-1.5 pl-6">
                                                <Label htmlFor="arco_request_date" className="text-xs text-neutral-600">
                                                    Fecha de solicitud del usuario (opcional)
                                                </Label>
                                                <Input
                                                    id="arco_request_date"
                                                    value={requestDate}
                                                    onChange={(e) => setRequestDate(e.target.value)}
                                                    placeholder="ej. 26 de noviembre de 2026"
                                                    className="h-8 text-xs"
                                                />
                                            </div>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="confirm_username" className="text-xs font-semibold">
                                            Escribe <code className="rounded bg-neutral-100 px-1.5 py-0.5 text-red-600 dark:bg-neutral-800">{expectedToken}</code> para confirmar:
                                        </Label>
                                        <Input
                                            id="confirm_username"
                                            value={confirmUsername}
                                            onChange={(e) => setConfirmUsername(e.target.value)}
                                            placeholder={expectedToken}
                                            autoComplete="off"
                                            className="h-9"
                                        />
                                    </div>
                                </form>
                            )}
                        </>
                    )}
                </div>

                <DialogFooter className="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => onOpenChange(false)}
                        disabled={submitting}
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="permanent-delete-user-form"
                        variant="destructive"
                        disabled={!canSubmit}
                        className="gap-1.5"
                    >
                        {submitting ? (
                            <>
                                <Loader2 className="h-4 w-4 animate-spin" />
                                Eliminando...
                            </>
                        ) : (
                            <>
                                <Trash2 className="h-4 w-4" />
                                Eliminar Permanentemente
                            </>
                        )}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
