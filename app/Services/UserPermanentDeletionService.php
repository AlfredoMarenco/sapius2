<?php

namespace App\Services;

use App\Mail\AccountDeletedEmail;
use App\Models\Certificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

class UserPermanentDeletionService
{
    /**
     * @return array<string, mixed>
     */
    public function inspect(User $target, ?User $actor = null, bool $allowSelf = false): array
    {
        $target->loadMissing('roles');
        $userId = (int) $target->id;

        $enrollmentsTotal = Schema::hasTable('inscripciones')
            ? DB::table('inscripciones')->where('user_id', $userId)->count()
            : 0;

        $enrollmentsAccepted = Schema::hasTable('inscripciones')
            ? DB::table('inscripciones')->where('user_id', $userId)->where('aceptado', 'si')->count()
            : 0;

        $enrollmentIds = Schema::hasTable('inscripciones')
            ? DB::table('inscripciones')->where('user_id', $userId)->pluck('id')->all()
            : [];

        $examsCount = (Schema::hasTable('examenes') && $enrollmentIds !== [])
            ? DB::table('examenes')->whereIn('inscripcion_id', $enrollmentIds)->count()
            : 0;

        $homeworkCount = Schema::hasTable('homework')
            ? DB::table('homework')->where('user_id', $userId)->count()
            : 0;

        $completedLessonsCount = Schema::hasTable('leccion_user')
            ? DB::table('leccion_user')->where('user_id', $userId)->count()
            : 0;

        $lessonUnlocksCount = Schema::hasTable('lesson_unlocks')
            ? DB::table('lesson_unlocks')->where('user_id', $userId)->count()
            : 0;

        $pdfAnswersCount = Schema::hasTable('alumno_pdf_respuestas')
            ? DB::table('alumno_pdf_respuestas')->where('user_id', $userId)->count()
            : 0;

        $strikesCount = Schema::hasTable('user_strike_histories')
            ? DB::table('user_strike_histories')->where('user_id', $userId)->count()
            : 0;

        $reviewsCount = (Schema::hasTable('reviews') && Schema::hasColumn('reviews', 'user_id'))
            ? DB::table('reviews')->where('user_id', $userId)->count()
            : 0;

        $notificationsCount = Schema::hasTable('notifications')
            ? DB::table('notifications')
                ->where('notifiable_id', $userId)
                ->whereIn('notifiable_type', [User::class, 'App\\User'])
                ->count()
            : 0;

        $certificatesCount = $this->countCertificates($userId);

        $socialAccountsCount = Schema::hasTable('social_facebook_accounts')
            ? DB::table('social_facebook_accounts')->where('user_id', $userId)->count()
            : 0;

        $authoredCoursesCount = (Schema::hasTable('cursos') && Schema::hasColumn('cursos', 'user_id'))
            ? DB::table('cursos')->where('user_id', $userId)->count()
            : 0;

        $assignedCohortsCount = (Schema::hasTable('cursos_programados') && Schema::hasColumn('cursos_programados', 'user_id'))
            ? DB::table('cursos_programados')->where('user_id', $userId)->count()
            : 0;

        $zoomClassesCount = (Schema::hasTable('zoom_classes') && Schema::hasColumn('zoom_classes', 'instructor_id'))
            ? DB::table('zoom_classes')->where('instructor_id', $userId)->count()
            : 0;

        $files = [];
        if (! empty($target->foto)) {
            $files[] = 'Fotografía de perfil';
        }
        if (! empty($target->documento_identificacion)) {
            $files[] = 'Documento de identificación';
        }
        if (! empty($target->pase_ingreso)) {
            $files[] = 'Pase de ingreso';
        }

        $personalDataFields = $this->collectPersonalDataFields($target);

        $blockingReasons = [];

        if (! $allowSelf && $actor && (int) $actor->id === $userId) {
            $blockingReasons[] = 'No puedes eliminar tu propia cuenta desde el panel de administración.';
        }

        if (! $allowSelf && $target->hasRole('admin') && Schema::hasTable('role_user') && Schema::hasTable('roles')) {
            $otherActiveAdmins = DB::table('users')
                ->join('role_user', 'role_user.user_id', '=', 'users.id')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('roles.slug', 'admin')
                ->where('users.activo', 'si')
                ->where('users.id', '!=', $userId)
                ->distinct()
                ->count('users.id');

            if ($otherActiveAdmins === 0) {
                $blockingReasons[] = 'No se puede eliminar al último administrador activo del sistema.';
            }
        }

        if ($authoredCoursesCount > 0) {
            $blockingReasons[] = "El usuario es autor de {$authoredCoursesCount} curso(s). Reasigna esos cursos antes de eliminar la cuenta.";
        }

        if ($assignedCohortsCount > 0) {
            $blockingReasons[] = "El usuario es instructor asignado en {$assignedCohortsCount} cohorte(s). Reasigna las cohortes antes de eliminar la cuenta.";
        }

        if ($zoomClassesCount > 0) {
            $blockingReasons[] = "El usuario tiene {$zoomClassesCount} clase(s) de Zoom asignadas como instructor.";
        }

        $roleSlug = strtolower((string) ($target->role ?: 'alumno'));
        $confirmToken = (string) ($target->username ?: $target->email ?: $target->id);

        return [
            'user' => [
                'id' => $userId,
                'name' => $target->nombre_completo ?: $target->name ?: $confirmToken,
                'username' => (string) ($target->username ?? ''),
                'email' => (string) ($target->email ?? ''),
                'role' => $roleSlug,
                'confirm_token' => $confirmToken,
            ],
            'counts' => [
                'enrollments_total' => $enrollmentsTotal,
                'enrollments_accepted' => $enrollmentsAccepted,
                'exams' => $examsCount,
                'homework' => $homeworkCount,
                'completed_lessons' => $completedLessonsCount,
                'lesson_unlocks' => $lessonUnlocksCount,
                'interactive_pdf_answers' => $pdfAnswersCount,
                'strikes' => $strikesCount,
                'reviews' => $reviewsCount,
                'notifications' => $notificationsCount,
                'certificates' => $certificatesCount,
                'social_accounts' => $socialAccountsCount,
                'authored_courses' => $authoredCoursesCount,
                'assigned_cohorts' => $assignedCohortsCount,
                'zoom_classes' => $zoomClassesCount,
            ],
            'files' => $files,
            'personal_data_fields' => $personalDataFields,
            'personal_data_summary' => $this->formatSpanishList($personalDataFields),
            'blocking_reasons' => $blockingReasons,
            'can_delete' => $blockingReasons === [],
            'requires_force_enrollments' => $enrollmentsTotal > 0,
        ];
    }

    /**
     * @param  array{
     *     force_with_enrollments?: bool,
     *     send_confirmation_email?: bool,
     *     request_date?: ?string,
     *     allow_self?: bool
     * }  $options
     * @return array{deleted_user_id: int, email_sent: bool, files_deleted: int}
     */
    public function deletePermanently(User $target, ?User $actor = null, array $options = []): array
    {
        $forceWithEnrollments = (bool) ($options['force_with_enrollments'] ?? false);
        $sendConfirmationEmail = (bool) ($options['send_confirmation_email'] ?? true);
        $requestDate = isset($options['request_date']) ? trim((string) $options['request_date']) : null;
        if ($requestDate === '') {
            $requestDate = null;
        }
        $allowSelf = (bool) ($options['allow_self'] ?? false);

        $summary = $this->inspect($target, $actor, $allowSelf);

        if (! $summary['can_delete']) {
            throw ValidationException::withMessages([
                'user' => $summary['blocking_reasons'][0],
            ]);
        }

        if ($summary['requires_force_enrollments'] && ! $forceWithEnrollments) {
            throw ValidationException::withMessages([
                'force_with_enrollments' => 'Esta cuenta tiene inscripciones registradas. Debes confirmar explícitamente la eliminación forzada de inscripciones y exámenes.',
            ]);
        }

        $userId = (int) $target->id;
        $roleSlug = strtolower((string) ($target->role ?: 'alumno'));
        $roleLabel = match ($roleSlug) {
            'admin' => 'administrador',
            'instructor' => 'instructor',
            default => 'alumno',
        };

        $snapshot = [
            'nombre' => (string) ($target->nombre ?? $target->first_name ?? ''),
            'apellido' => (string) ($target->apellido ?? $target->last_name ?? ''),
            'nombre_completo' => (string) ($target->nombre_completo ?: $target->name ?: ''),
            'username' => (string) ($target->username ?? ''),
            'email' => (string) ($target->email ?? ''),
            'role_label' => $roleLabel,
            'deleted_data_summary' => $summary['personal_data_summary'],
            'request_date' => $requestDate,
        ];

        $filesToDelete = [
            'foto' => $target->foto ? (string) $target->foto : null,
            'documento_identificacion' => $target->documento_identificacion ? (string) $target->documento_identificacion : null,
            'pase_ingreso' => $target->pase_ingreso ? (string) $target->pase_ingreso : null,
        ];

        if (! empty($target->session_id)) {
            try {
                Session::getHandler()->destroy((string) $target->session_id);
            } catch (\Throwable) {
                // Ignorar si la sesión ya expiró o el driver no soporta destroy
            }
        }

        DB::transaction(function () use ($userId, $snapshot): void {
            if (Schema::hasTable('inscripciones')) {
                $enrollmentIds = DB::table('inscripciones')
                    ->where('user_id', $userId)
                    ->pluck('id')
                    ->all();

                if ($enrollmentIds !== []) {
                    if (Schema::hasTable('examenes')) {
                        DB::table('examenes')->whereIn('inscripcion_id', $enrollmentIds)->delete();
                    }
                    if (Schema::hasTable('examenes_backup') && Schema::hasColumn('examenes_backup', 'inscripcion_id')) {
                        DB::table('examenes_backup')->whereIn('inscripcion_id', $enrollmentIds)->delete();
                    }
                    DB::table('inscripciones')->whereIn('id', $enrollmentIds)->delete();
                }
            }

            foreach ([
                'alumno_pdf_respuestas',
                'homework',
                'leccion_user',
                'lesson_unlocks',
                'user_strike_histories',
                'social_facebook_accounts',
                'user_fiscal_profiles',
                'material_shipments',
                'student_shipping_addresses',
                'user_devices',
                'user_platform_licenses',
                'device_slot_orders',
            ] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('user_id', $userId)->delete();
                }
            }

            if (Schema::hasTable('support_conversations')) {
                $conversationIds = DB::table('support_conversations')
                    ->where('user_id', $userId)
                    ->pluck('id')
                    ->all();
                if ($conversationIds !== [] && Schema::hasTable('support_messages')) {
                    DB::table('support_messages')->whereIn('conversation_id', $conversationIds)->delete();
                }
                DB::table('support_conversations')->where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('support_tickets')) {
                $ticketIds = DB::table('support_tickets')
                    ->where('user_id', $userId)
                    ->pluck('id')
                    ->all();
                if ($ticketIds !== [] && Schema::hasTable('support_ticket_replies')) {
                    DB::table('support_ticket_replies')->whereIn('ticket_id', $ticketIds)->delete();
                }
                if (Schema::hasTable('support_ticket_replies')) {
                    DB::table('support_ticket_replies')->where('user_id', $userId)->delete();
                }
                DB::table('support_tickets')->where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('sat_invoices')) {
                DB::table('sat_invoices')->where('user_id', $userId)->update(['user_id' => null]);
            }

            if (Schema::hasTable('reviews') && Schema::hasColumn('reviews', 'user_id')) {
                DB::table('reviews')->where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('notifications')) {
                DB::table('notifications')
                    ->where('notifiable_id', $userId)
                    ->whereIn('notifiable_type', [User::class, 'App\\User'])
                    ->delete();
            }

            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_id', $userId)
                    ->whereIn('tokenable_type', [User::class, 'App\\User'])
                    ->delete();
            }

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }

            if ($snapshot['email'] !== '') {
                if (Schema::hasTable('password_resets')) {
                    DB::table('password_resets')->where('email', $snapshot['email'])->delete();
                }
                if (Schema::hasTable('password_reset_tokens')) {
                    DB::table('password_reset_tokens')->where('email', $snapshot['email'])->delete();
                }
            }

            if (Schema::hasTable('role_user')) {
                DB::table('role_user')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('permission_user')) {
                DB::table('permission_user')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('model_has_roles')) {
                DB::table('model_has_roles')
                    ->where('model_id', $userId)
                    ->whereIn('model_type', [User::class, 'App\\User'])
                    ->delete();
            }
            if (Schema::hasTable('model_has_permissions')) {
                DB::table('model_has_permissions')
                    ->where('model_id', $userId)
                    ->whereIn('model_type', [User::class, 'App\\User'])
                    ->delete();
            }

            $this->deleteCertificates($userId);

            DB::table('users')->where('id', $userId)->delete();
        });

        $filesDeleted = $this->deleteUserFiles($filesToDelete);

        $constanciaPath = storage_path("app/fiscal/constancias/constancia-user-{$userId}.pdf");
        if (is_file($constanciaPath) && @unlink($constanciaPath)) {
            $filesDeleted++;
        }

        $emailSent = false;
        if ($sendConfirmationEmail && $snapshot['email'] !== '' && filter_var($snapshot['email'], FILTER_VALIDATE_EMAIL)) {
            try {
                $supportEmail = config('mail.to_support', 'atencion@sapius.com.mx') ?: 'atencion@sapius.com.mx';
                Mail::to($snapshot['email'])
                    ->cc($supportEmail)
                    ->send(new AccountDeletedEmail($snapshot));
                $emailSent = true;
            } catch (\Throwable $e) {
                Log::warning("Error enviando AccountDeletedEmail para usuario #{$userId}: {$e->getMessage()}");
            }
        }

        Log::info('User account permanently deleted (ARCO)', [
            'deleted_user_id' => $userId,
            'actor_id' => $actor?->id,
            'force_with_enrollments' => $forceWithEnrollments,
            'had_enrollments' => $summary['counts']['enrollments_total'] > 0,
            'files_deleted' => $filesDeleted,
            'email_sent' => $emailSent,
        ]);

        return [
            'deleted_user_id' => $userId,
            'email_sent' => $emailSent,
            'files_deleted' => $filesDeleted,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function collectPersonalDataFields(User $user): array
    {
        $fields = [];

        if (! empty($user->nombre) || ! empty($user->apellido)) {
            $fields[] = 'nombre';
        }
        if (! empty($user->email)) {
            $fields[] = 'correo electrónico';
        }
        if (! empty($user->telefono)) {
            $fields[] = 'teléfono';
        }
        if (! empty($user->folio)) {
            $fields[] = 'folio CENEVAL';
        }
        if (! empty($user->universidad_procedencia)) {
            $fields[] = 'universidad de procedencia';
        }
        if (! empty($user->especialidad)) {
            $fields[] = 'especialidad';
        }
        if (! empty($user->fecha_sustentacion)) {
            $fields[] = 'fecha de sustentación';
        }
        if (! empty($user->foto)) {
            $fields[] = 'fotografía de perfil';
        }
        if (! empty($user->documento_identificacion)) {
            $fields[] = 'documento de identificación';
        }
        if (! empty($user->pase_ingreso)) {
            $fields[] = 'pase de ingreso';
        }

        if ($fields === []) {
            $fields[] = 'datos de registro';
        }

        return $fields;
    }

    /**
     * @param  array<int, string>  $items
     */
    private function formatSpanishList(array $items): string
    {
        $count = count($items);
        if ($count === 0) {
            return 'datos de registro';
        }
        if ($count === 1) {
            return $items[0];
        }
        if ($count === 2) {
            return $items[0].' y '.$items[1];
        }

        $last = array_pop($items);

        return implode(', ', $items).' y '.$last;
    }

    private function countCertificates(int $userId): int
    {
        try {
            if (Certificate::defaultHasTable()) {
                return DB::table('certificates')->where('user_id', $userId)->count();
            }

            $sqlitePath = method_exists(Certificate::class, 'sqlitePath')
                ? Certificate::sqlitePath()
                : storage_path('app/certificates.sqlite');
            if (is_file($sqlitePath) && Schema::connection('certificates_sqlite')->hasTable('certificates')) {
                return DB::connection('certificates_sqlite')->table('certificates')->where('user_id', $userId)->count();
            }
        } catch (\Throwable) {
            //
        }

        return 0;
    }

    private function deleteCertificates(int $userId): void
    {
        try {
            if (Certificate::defaultHasTable()) {
                DB::table('certificates')->where('user_id', $userId)->delete();
            }

            $sqlitePath = method_exists(Certificate::class, 'sqlitePath')
                ? Certificate::sqlitePath()
                : storage_path('app/certificates.sqlite');
            if (is_file($sqlitePath) && Schema::connection('certificates_sqlite')->hasTable('certificates')) {
                DB::connection('certificates_sqlite')->table('certificates')->where('user_id', $userId)->delete();
            }
        } catch (\Throwable $e) {
            Log::warning("No se pudieron limpiar certificados del usuario #{$userId}: {$e->getMessage()}");
        }
    }

    /**
     * @param  array{foto: ?string, documento_identificacion: ?string, pase_ingreso: ?string}  $files
     */
    private function deleteUserFiles(array $files): int
    {
        $deleted = 0;

        $map = [
            'foto' => [
                storage_path('app/images/usuarios'),
                storage_path('app/public/images/usuarios'),
            ],
            'documento_identificacion' => [
                storage_path('app/documentos/identificaciones'),
            ],
            'pase_ingreso' => [
                storage_path('app/documentos/pases'),
            ],
        ];

        foreach ($map as $key => $directories) {
            $raw = $files[$key] ?? null;
            if (empty($raw)) {
                continue;
            }

            $safeFilename = basename($raw);
            if ($safeFilename === '' || $safeFilename === '.' || $safeFilename === '..') {
                continue;
            }

            foreach ($directories as $dir) {
                $baseDir = realpath($dir);
                if ($baseDir === false) {
                    continue;
                }

                $candidatePath = realpath($baseDir.DIRECTORY_SEPARATOR.$safeFilename);
                if (
                    $candidatePath !== false
                    && is_file($candidatePath)
                    && str_starts_with($candidatePath, $baseDir.DIRECTORY_SEPARATOR)
                ) {
                    if (@unlink($candidatePath)) {
                        $deleted++;
                    }
                }
            }
        }

        return $deleted;
    }
}
