<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QaFeedbackBotController extends Controller
{
    public const VALID_ADMIN_STATUSES = ['pending', 'resolved', 'verified'];

    public const VALID_AGENT_STATUSES = ['pending', 'in_progress', 'resolved', 'needs_review', 'verified', 'rejected'];

    public const VALID_DEFECT_TYPES = ['server_error', 'broken_action', 'legacy_parity', 'visual_copy'];

    public const VALID_PERSPECTIVES = ['designer', 'student', 'admin', 'engineering'];

    public const PASS_COOKIE_NAME = 'qa_admin_active';

    public static function isEnabled(): bool
    {
        return (bool) config('elearning.qa_bot_enabled', true);
    }

    /**
     * @return array<int, string>
     */
    public static function allowedEmails(): array
    {
        $raw = config('elearning.qa_bot_allowed_emails', []);
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($email): string => strtolower(trim((string) $email)),
            $raw
        )));
    }

    public static function isAllowedEmail(?string $email): bool
    {
        $allowed = self::allowedEmails();
        if ($allowed === []) {
            return true;
        }

        $normalized = strtolower(trim((string) $email));

        return $normalized !== '' && in_array($normalized, $allowed, true);
    }

    public static function isAllowedAdminUser(?User $user): bool
    {
        return $user !== null
            && ($user->activo ?? 'si') === 'si'
            && $user->role === 'admin'
            && self::isAllowedEmail($user->email);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $reviewer
     */
    public static function isReportOwnedByReviewer(array $report, array $reviewer): bool
    {
        $authorEmail = strtolower(trim((string) ($report['author']['email'] ?? '')));
        $reviewerEmail = strtolower(trim((string) ($reviewer['email'] ?? '')));

        if ($authorEmail !== '' && $reviewerEmail !== '') {
            return $authorEmail === $reviewerEmail;
        }

        $authorId = (string) ($report['author']['id'] ?? '');
        $reviewerId = (string) ($reviewer['id'] ?? '');

        return $authorId !== '' && $authorId === $reviewerId;
    }

    public static function createReviewerPassToken(User $admin): string
    {
        $payload = [
            'admin_id' => $admin->id,
            'name' => trim((string) ($admin->nombre_completo ?: $admin->name ?: 'Administrador')),
            'email' => $admin->email,
            'exp' => now()->addDays(7)->timestamp,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $payloadB64 = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $payloadB64, (string) config('app.key'));

        return "{$payloadB64}.{$sig}";
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function verifyReviewerPassToken(?string $token): ?array
    {
        if (! is_string($token) || ! str_contains($token, '.')) {
            return null;
        }

        $appKey = (string) config('app.key');
        if ($appKey === '') {
            return null;
        }

        [$payloadB64, $sig] = explode('.', $token, 2);
        if ($payloadB64 === '' || $sig === '') {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $payloadB64, $appKey);
        if (! hash_equals($expectedSig, $sig)) {
            return null;
        }

        $padded = strtr($payloadB64, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decodedJson = base64_decode($padded, true);
        if ($decodedJson === false) {
            return null;
        }

        $data = json_decode($decodedJson, true);
        if (! is_array($data) || empty($data['admin_id']) || (int) ($data['exp'] ?? 0) < time()) {
            return null;
        }

        return $data;
    }

    /**
     * @return array{
     *     reviewer: array{id: int|string, name: string, email: string|null},
     *     active_account: array{id: int|string, name: string, email: string|null, role: string}|null,
     *     via_pass: bool
     * }|null
     */
    public static function resolveReviewerFromRequest(Request $request): ?array
    {
        if (! self::isEnabled()) {
            return null;
        }

        $user = null;
        try {
            $user = $request->user();
        } catch (\Throwable) {
            $user = null;
        }

        if (self::isAllowedAdminUser($user)) {
            $adminName = trim((string) ($user->nombre_completo ?: $user->name ?: 'Administrador'));

            return [
                'reviewer' => [
                    'id' => $user->id,
                    'name' => $adminName,
                    'email' => $user->email,
                ],
                'active_account' => [
                    'id' => $user->id,
                    'name' => $adminName,
                    'email' => $user->email,
                    'role' => 'admin',
                ],
                'via_pass' => false,
            ];
        }

        $token = $request->cookie(self::PASS_COOKIE_NAME);
        $tokenData = self::verifyReviewerPassToken(is_string($token) ? $token : null);
        if ($tokenData === null) {
            return null;
        }

        $adminUser = null;
        $dbChecked = false;
        try {
            $adminUser = User::find($tokenData['admin_id']);
            $dbChecked = true;
        } catch (\Throwable) {
            $dbChecked = false;
        }

        if ($dbChecked) {
            if (! self::isAllowedAdminUser($adminUser)) {
                return null;
            }
        } elseif (! self::isAllowedEmail(is_string($tokenData['email'] ?? null) ? $tokenData['email'] : null)) {
            return null;
        }

        $activeAccount = null;
        if ($user) {
            $activeAccount = [
                'id' => $user->id,
                'name' => trim((string) ($user->nombre_completo ?: $user->name ?: $user->email)),
                'email' => $user->email,
                'role' => $user->role,
            ];
        }

        return [
            'reviewer' => [
                'id' => $adminUser ? $adminUser->id : $tokenData['admin_id'],
                'name' => $adminUser
                    ? trim((string) ($adminUser->nombre_completo ?: $adminUser->name ?: 'Administrador'))
                    : (string) ($tokenData['name'] ?? 'Administrador'),
                'email' => $adminUser ? $adminUser->email : ($tokenData['email'] ?? null),
            ],
            'active_account' => $activeAccount,
            'via_pass' => true,
        ];
    }

    public static function baseDirectory(): string
    {
        return storage_path('app/qa-bot');
    }

    public static function reportsFilePath(): string
    {
        return self::baseDirectory().DIRECTORY_SEPARATOR.'reports.json';
    }

    public static function screenshotsDirectory(): string
    {
        return self::baseDirectory().DIRECTORY_SEPARATOR.'screenshots';
    }

    public static function ensureStorageDirectories(): void
    {
        foreach ([self::baseDirectory(), self::screenshotsDirectory()] as $directory) {
            if (! is_dir($directory)) {
                @mkdir($directory, 0775, true);
            }
            @chmod($directory, 0775);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function readReports(): array
    {
        self::ensureStorageDirectories();
        $path = self::reportsFilePath();

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $contents = @file_get_contents($path);
        if (! is_string($contents) || trim($contents) === '') {
            return [];
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $reports
     */
    public static function writeReports(array $reports): void
    {
        self::ensureStorageDirectories();
        $path = self::reportsFilePath();
        $encoded = json_encode(
            array_values($reports),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($encoded === false) {
            throw new \RuntimeException('No se pudo serializar el archivo de reportes QA.');
        }

        @file_put_contents($path, $encoded, LOCK_EX);
        @chmod($path, 0660);
    }

    /**
     * Execute an atomic read-modify-write operation on reports.json.
     *
     * @template T
     *
     * @param  callable(array<int, array<string, mixed>>): array{0: array<int, array<string, mixed>>, 1: T}  $callback
     * @return T
     */
    public static function mutateReports(callable $callback): mixed
    {
        self::ensureStorageDirectories();
        $path = self::reportsFilePath();
        $handle = @fopen($path, 'c+b');

        if ($handle === false) {
            throw new \RuntimeException('No se pudo abrir el archivo de reportes QA.');
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new \RuntimeException('No se pudo bloquear el archivo de reportes QA.');
            }

            $contents = stream_get_contents($handle);
            $decoded = is_string($contents) && trim($contents) !== '' ? json_decode($contents, true) : [];
            $reports = is_array($decoded) ? array_values($decoded) : [];

            [$updatedReports, $result] = $callback($reports);

            $encoded = json_encode(
                array_values($updatedReports),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            if ($encoded === false) {
                throw new \RuntimeException('No se pudo serializar el archivo de reportes QA.');
            }

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $encoded);
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        @chmod($path, 0660);

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $reports
     * @return array<int, array<string, mixed>>
     */
    public static function sortReportsNewestFirst(array $reports): array
    {
        usort($reports, function (array $a, array $b): int {
            $timeA = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
            $timeB = strtotime((string) ($b['created_at'] ?? '')) ?: 0;

            if ($timeA !== $timeB) {
                return $timeB <=> $timeA;
            }

            return strcmp((string) ($b['id'] ?? ''), (string) ($a['id'] ?? ''));
        });

        return $reports;
    }

    public function index(Request $request): JsonResponse
    {
        $context = $this->authorizeReviewer($request);
        $reviewer = $context['reviewer'];

        $allReports = self::sortReportsNewestFirst(self::readReports());

        // Private filtering: each reviewer only sees their own submitted reports
        $reports = array_values(array_filter($allReports, function (array $report) use ($reviewer): bool {
            return self::isReportOwnedByReviewer($report, $reviewer);
        }));

        $counts = [
            'pending' => 0,
            'in_progress' => 0,
            'resolved' => 0,
            'needs_review' => 0,
            'verified' => 0,
            'rejected' => 0,
            'total' => count($reports),
        ];

        foreach ($reports as $report) {
            $status = (string) ($report['status'] ?? 'pending');
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }

        return response()->json([
            'reports' => array_slice($reports, 0, 50),
            'counts' => $counts,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $context = $this->authorizeReviewer($request);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'defect_type' => ['nullable', 'string', 'in:'.implode(',', self::VALID_DEFECT_TYPES)],
            'perspective' => ['nullable', 'string', 'in:'.implode(',', self::VALID_PERSPECTIVES)],
            'url' => ['nullable', 'string', 'max:2000'],
            'component' => ['nullable', 'string', 'max:255'],
            'viewport' => ['nullable', 'string', 'max:100'],
            'user_agent' => ['nullable', 'string', 'max:500'],
            'console_errors' => ['nullable', 'array', 'max:20'],
            'console_errors.*' => ['nullable'],
            'server_exception' => ['nullable', 'array'],
            'screenshot' => ['nullable', 'string', 'max:8000000'],
            'grill_me' => ['nullable', 'boolean'],
        ]);

        $decodedScreenshot = null;
        if (! empty($validated['screenshot'])) {
            $decodedScreenshot = $this->parseBase64Screenshot((string) $validated['screenshot']);
        }

        $userAgent = $validated['user_agent'] ?? $request->userAgent();
        $now = now()->toIso8601String();
        $logExcerpt = $this->tailLaravelLog(35);

        $createdReport = self::mutateReports(function (array $reports) use (
            $validated,
            $decodedScreenshot,
            $context,
            $userAgent,
            $now,
            $logExcerpt
        ): array {
            $id = $this->nextReportId($reports);
            $screenshotUrl = null;
            $screenshotFile = null;

            if ($decodedScreenshot !== null) {
                $filename = $id.'.'.$decodedScreenshot['extension'];
                $fullPath = self::screenshotsDirectory().DIRECTORY_SEPARATOR.$filename;
                @file_put_contents($fullPath, $decodedScreenshot['binary'], LOCK_EX);
                @chmod($fullPath, 0660);
                $screenshotUrl = '/admin/qa-bot/screenshots/'.$filename;
                $screenshotFile = $filename;
            }

            $defectType = $validated['defect_type']
                ?? (! empty($validated['server_exception']) ? 'server_error' : 'broken_action');

            $perspective = $validated['perspective'] ?? match ($defectType) {
                'visual_copy' => 'designer',
                'server_error' => 'engineering',
                default => ($context['active_account']['role'] ?? '') === 'alumno' ? 'student' : 'admin',
            };

            $report = [
                'id' => $id,
                'status' => 'pending',
                'defect_type' => $defectType,
                'perspective' => $perspective,
                'message' => trim((string) $validated['message']),
                'url' => $validated['url'] ?? null,
                'component' => $validated['component'] ?? null,
                'viewport' => $validated['viewport'] ?? null,
                'user_agent' => $userAgent,
                'console_errors' => array_values($validated['console_errors'] ?? []),
                'server_exception' => $validated['server_exception'] ?? null,
                'laravel_log_excerpt' => $logExcerpt,
                'screenshot_url' => $screenshotUrl,
                'screenshot_file' => $screenshotFile,
                'author' => $context['reviewer'],
                'tested_as' => $context['active_account'],
                'agent_reply' => null,
                'follow_up_message' => null,
                'follow_ups' => [],
                'grill_me' => (bool) ($validated['grill_me'] ?? false),
                'grill_question' => null,
                'grill_history' => [],
                'grill_ready_to_execute' => false,
                'created_at' => $now,
                'updated_at' => $now,
                'resolved_at' => null,
            ];

            $reports[] = $report;

            return [$reports, $report];
        });

        return response()->json([
            'report' => $createdReport,
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $context = $this->authorizeReviewer($request);
        $reviewer = $context['reviewer'];

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', self::VALID_ADMIN_STATUSES)],
            'follow_up_message' => ['nullable', 'string', 'max:5000'],
            'grill_answer' => ['nullable', 'string', 'max:5000'],
            'grill_finish' => ['nullable', 'boolean'],
        ]);

        if (
            empty($validated['status']) &&
            empty(trim((string) ($validated['follow_up_message'] ?? ''))) &&
            empty(trim((string) ($validated['grill_answer'] ?? '')))
        ) {
            throw ValidationException::withMessages([
                'status' => 'Debes indicar un nuevo estado, un mensaje de seguimiento o una respuesta.',
            ]);
        }

        $authorName = $context['reviewer']['name'];
        $now = now()->toIso8601String();

        $updatedReport = self::mutateReports(function (array $reports) use (
            $id,
            $validated,
            $authorName,
            $reviewer,
            $now
        ): array {
            $foundIndex = null;
            foreach ($reports as $index => $report) {
                if (($report['id'] ?? null) === $id) {
                    $foundIndex = $index;
                    break;
                }
            }

            if ($foundIndex === null) {
                abort(404, 'Reporte QA no encontrado.');
            }

            $report = $reports[$foundIndex];
            if (! self::isReportOwnedByReviewer($report, $reviewer)) {
                abort(403, 'No tienes permiso para actualizar este reporte.');
            }

            $followUp = isset($validated['follow_up_message'])
                ? trim((string) $validated['follow_up_message'])
                : '';

            if ($followUp !== '') {
                $report['follow_up_message'] = $followUp;
                $followUps = is_array($report['follow_ups'] ?? null) ? $report['follow_ups'] : [];
                $followUps[] = [
                    'message' => $followUp,
                    'author' => $authorName,
                    'created_at' => $now,
                ];
                $report['follow_ups'] = $followUps;

                if (empty($validated['status'])) {
                    $report['status'] = 'pending';
                    $report['resolved_at'] = null;
                }
            }

            $grillAnswer = isset($validated['grill_answer'])
                ? trim((string) $validated['grill_answer'])
                : '';

            if ($grillAnswer !== '') {
                $currentQuestion = $report['grill_question'] ?? null;
                $history = is_array($report['grill_history'] ?? null) ? $report['grill_history'] : [];
                $history[] = [
                    'question' => is_array($currentQuestion)
                        ? ($currentQuestion['question'] ?? 'Pregunta de perfilado')
                        : 'Pregunta de perfilado',
                    'options' => is_array($currentQuestion) ? ($currentQuestion['options'] ?? []) : [],
                    'answer' => $grillAnswer,
                    'author' => $authorName,
                    'answered_at' => $now,
                ];
                $report['grill_history'] = $history;
                $report['grill_question'] = null;
                if (! empty($validated['grill_finish'])) {
                    $report['grill_ready_to_execute'] = true;
                }
                $report['status'] = 'pending';
                $report['resolved_at'] = null;
            }

            if (! empty($validated['status']) && $grillAnswer === '') {
                $report['status'] = $validated['status'];
                if ($validated['status'] === 'resolved' || $validated['status'] === 'verified') {
                    $report['resolved_at'] = $report['resolved_at'] ?? $now;
                } elseif ($validated['status'] === 'pending') {
                    $report['resolved_at'] = null;
                }
            }

            $report['updated_at'] = $now;
            $reports[$foundIndex] = $report;

            return [$reports, $report];
        });

        return response()->json([
            'report' => $updatedReport,
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $context = $this->authorizeReviewer($request);
        $reviewer = $context['reviewer'];

        $deletedScreenshot = self::mutateReports(function (array $reports) use ($id, $reviewer): array {
            $foundIndex = null;
            foreach ($reports as $index => $report) {
                if (($report['id'] ?? null) === $id) {
                    $foundIndex = $index;
                    break;
                }
            }

            if ($foundIndex === null) {
                abort(404, 'Reporte QA no encontrado.');
            }

            if (! self::isReportOwnedByReviewer($reports[$foundIndex], $reviewer)) {
                abort(403, 'No tienes permiso para eliminar este reporte.');
            }

            $screenshotFile = $reports[$foundIndex]['screenshot_file'] ?? null;
            if (! $screenshotFile && ! empty($reports[$foundIndex]['screenshot_url'])) {
                $screenshotFile = basename((string) $reports[$foundIndex]['screenshot_url']);
            }

            array_splice($reports, $foundIndex, 1);

            return [array_values($reports), $screenshotFile];
        });

        if (is_string($deletedScreenshot) && $deletedScreenshot !== '') {
            $path = self::screenshotsDirectory().DIRECTORY_SEPARATOR.basename($deletedScreenshot);
            if (is_file($path)) {
                @unlink($path);
            }
        }

        return response()->json([
            'deleted' => true,
            'id' => $id,
        ]);
    }

    public function screenshot(Request $request, string $filename): BinaryFileResponse
    {
        $context = $this->authorizeReviewer($request);
        $reviewer = $context['reviewer'];

        $safeName = basename($filename);
        if (! preg_match('/^[A-Za-z0-9_.-]+\.(png|jpe?g|webp)$/i', $safeName)) {
            abort(404);
        }

        // Validate that the reviewer owns the report associated with this screenshot
        $reports = self::readReports();
        $isOwner = false;
        foreach ($reports as $report) {
            $reportFile = $report['screenshot_file'] ?? null;
            if (! $reportFile && ! empty($report['screenshot_url'])) {
                $reportFile = basename((string) $report['screenshot_url']);
            }
            if ($reportFile === $safeName) {
                if (self::isReportOwnedByReviewer($report, $reviewer)) {
                    $isOwner = true;
                }
                break;
            }
        }

        if (! $isOwner) {
            abort(403, 'No tienes permiso para ver esta captura.');
        }

        $path = self::screenshotsDirectory().DIRECTORY_SEPARATOR.$safeName;
        if (! is_file($path)) {
            abort(404);
        }

        $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        $mimeType = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function revokePass(Request $request): JsonResponse
    {
        if (! self::isEnabled()) {
            abort(404);
        }

        Cookie::queue(Cookie::forget(self::PASS_COOKIE_NAME));

        return response()->json(['revoked' => true]);
    }

    /**
     * @return array{
     *     reviewer: array{id: int|string, name: string, email: string|null},
     *     active_account: array{id: int|string, name: string, email: string|null, role: string}|null,
     *     via_pass: bool
     * }
     */
    private function authorizeReviewer(Request $request): array
    {
        if (! self::isEnabled()) {
            abort(404);
        }

        $context = self::resolveReviewerFromRequest($request);
        if ($context !== null) {
            return $context;
        }

        if (! $request->user()) {
            if ($request->expectsJson()) {
                throw new HttpResponseException(response()->json(['message' => 'Unauthenticated.'], 401));
            }

            throw new HttpResponseException(redirect()->route('login'));
        }

        if ($request->expectsJson()) {
            throw new HttpResponseException(response()->json(['message' => 'No tienes permisos para acceder al Bot QA.'], 403));
        }

        throw new HttpResponseException(redirect()->route('dashboard'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $reports
     */
    private function nextReportId(array $reports): string
    {
        $max = 0;
        foreach ($reports as $report) {
            if (preg_match('/^QA-(\d+)$/', (string) ($report['id'] ?? ''), $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return sprintf('QA-%03d', $max + 1);
    }

    /**
     * @return array{extension: string, binary: string}
     */
    private function parseBase64Screenshot(string $dataUrl): array
    {
        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/is', trim($dataUrl), $matches)) {
            throw ValidationException::withMessages([
                'screenshot' => 'La captura debe ser una imagen PNG, JPG o WEBP válida.',
            ]);
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                'screenshot' => 'No se pudo decodificar la imagen adjunta.',
            ]);
        }

        if (strlen($binary) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'screenshot' => 'La captura no debe superar los 5 MB.',
            ]);
        }

        $rawExt = strtolower($matches[1]);
        $extension = $rawExt === 'jpeg' ? 'jpg' : $rawExt;

        return [
            'extension' => $extension,
            'binary' => $binary,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function tailLaravelLog(int $linesCount): array
    {
        $logPath = storage_path('logs/laravel.log');
        if (! is_file($logPath) || ! is_readable($logPath)) {
            return [];
        }

        $handle = @fopen($logPath, 'rb');
        if ($handle === false) {
            return [];
        }

        try {
            $fileSize = filesize($logPath);
            if ($fileSize === false || $fileSize === 0) {
                return [];
            }

            $maxBytes = min($fileSize, 65536);
            fseek($handle, -$maxBytes, SEEK_END);
            $chunk = fread($handle, $maxBytes);
            if (! is_string($chunk) || $chunk === '') {
                return [];
            }

            $lines = preg_split("/\r\n|\n|\r/", trim($chunk)) ?: [];

            return array_slice($lines, -$linesCount);
        } finally {
            fclose($handle);
        }
    }
}
