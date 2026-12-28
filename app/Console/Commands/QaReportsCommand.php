<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\QaFeedbackBotController;
use Illuminate\Console\Command;

class QaReportsCommand extends Command
{
    protected $signature = 'qa:reports
                            {action=list : Acción a ejecutar (list|show|update)}
                            {id? : ID del reporte (ej. QA-001)}
                            {--status= : Filtro de estado en list o nuevo estado en update}
                            {--perspective= : Filtro opcional por perspectiva (designer|student|admin|engineering|desktop)}
                            {--platform= : Filtro opcional por plataforma (desktop|web)}
                            {--reply= : Respuesta de Antigravity para el revisor}
                            {--question= : Pregunta interactiva para perfilar la idea en el Bot QA}
                            {--options= : Opciones en JSON array para la pregunta interactiva}';

    protected $description = 'Gestiona los reportes QA enviados desde el bot flotante en storage/app/qa-bot/reports.json';

    public function handle(): int
    {
        $action = strtolower((string) $this->argument('action'));

        return match ($action) {
            'list' => $this->handleList(),
            'show' => $this->handleShow(),
            'update' => $this->handleUpdate(),
            default => $this->failWithMessage("Acción no válida '{$action}'. Usa: list, show o update."),
        };
    }

    private function handleList(): int
    {
        $reports = QaFeedbackBotController::sortReportsNewestFirst(
            QaFeedbackBotController::readReports()
        );

        $statusFilter = $this->option('status');
        if (is_string($statusFilter) && $statusFilter !== '') {
            $reports = array_values(array_filter(
                $reports,
                fn (array $report): bool => ($report['status'] ?? null) === $statusFilter
            ));
        }

        $perspectiveFilter = $this->option('perspective');
        if (is_string($perspectiveFilter) && $perspectiveFilter !== '') {
            $reports = array_values(array_filter(
                $reports,
                fn (array $report): bool => ($report['perspective'] ?? null) === $perspectiveFilter
            ));
        }

        $platformFilter = $this->option('platform');
        if (is_string($platformFilter) && $platformFilter !== '') {
            $reports = array_values(array_filter(
                $reports,
                function (array $report) use ($platformFilter): bool {
                    $platform = strtolower((string) ($report['platform'] ?? ''));
                    $component = (string) ($report['component'] ?? '');
                    $viewport = (string) ($report['viewport'] ?? '');
                    $isDesktop = $platform === 'desktop' || str_contains($component, 'Desktop') || str_contains($viewport, 'Desktop');

                    return $platformFilter === 'desktop' ? $isDesktop : ! $isDesktop;
                }
            ));
        }

        $this->outputJson($reports);

        return self::SUCCESS;
    }

    private function handleShow(): int
    {
        $id = $this->argument('id');
        if (! is_string($id) || trim($id) === '') {
            return $this->failWithMessage('Debes especificar el ID del reporte. Ejemplo: php artisan qa:reports show QA-001');
        }

        $reports = QaFeedbackBotController::readReports();
        foreach ($reports as $report) {
            if (($report['id'] ?? null) === $id) {
                if (! empty($report['screenshot_file'])) {
                    $screenshotPath = QaFeedbackBotController::screenshotsDirectory()
                        .DIRECTORY_SEPARATOR
                        .basename((string) $report['screenshot_file']);
                    $report['screenshot_local_path'] = is_file($screenshotPath) ? $screenshotPath : null;
                }

                $this->outputJson($report);

                return self::SUCCESS;
            }
        }

        return $this->failWithMessage("No se encontró el reporte '{$id}'.");
    }

    private function handleUpdate(): int
    {
        $id = $this->argument('id');
        if (! is_string($id) || trim($id) === '') {
            return $this->failWithMessage('Debes especificar el ID del reporte. Ejemplo: php artisan qa:reports update QA-001 --status=resolved');
        }

        $newStatus = $this->option('status');
        $reply = $this->option('reply');
        $question = $this->option('question');
        $optionsRaw = $this->option('options');

        if (
            ($newStatus === null || $newStatus === '') &&
            $reply === null &&
            ($question === null || trim((string) $question) === '')
        ) {
            return $this->failWithMessage('Debes proporcionar al menos --status, --reply o --question para actualizar el reporte.');
        }

        if (is_string($newStatus) && $newStatus !== '' && ! in_array($newStatus, QaFeedbackBotController::VALID_AGENT_STATUSES, true)) {
            $allowed = implode(', ', QaFeedbackBotController::VALID_AGENT_STATUSES);

            return $this->failWithMessage("Estado inválido '{$newStatus}'. Permitidos: {$allowed}");
        }

        $now = now()->toIso8601String();
        $updated = QaFeedbackBotController::mutateReports(function (array $reports) use ($id, $newStatus, $reply, $question, $optionsRaw, $now): array {
            $foundIndex = null;
            foreach ($reports as $index => $report) {
                if (($report['id'] ?? null) === $id) {
                    $foundIndex = $index;
                    break;
                }
            }

            if ($foundIndex === null) {
                return [$reports, null];
            }

            $report = $reports[$foundIndex];

            if (is_string($newStatus) && $newStatus !== '') {
                $report['status'] = $newStatus;
                if ($newStatus === 'resolved' || $newStatus === 'verified') {
                    $report['resolved_at'] = $now;
                } elseif ($newStatus === 'rejected') {
                    $report['resolved_at'] = null;
                    $report['rejected_at'] = $now;
                } elseif (in_array($newStatus, ['pending', 'in_progress', 'needs_review'], true)) {
                    $report['resolved_at'] = null;
                    $report['rejected_at'] = null;
                }
            }

            if ($reply !== null) {
                $report['agent_reply'] = (string) $reply;
            }

            if (is_string($question) && trim($question) !== '') {
                $options = [];
                if (is_string($optionsRaw) && trim($optionsRaw) !== '') {
                    $decoded = json_decode($optionsRaw, true);
                    if (is_array($decoded)) {
                        $options = array_values(array_map('strval', $decoded));
                    } else {
                        $options = array_values(array_filter(array_map('trim', explode('|', $optionsRaw))));
                    }
                }
                $report['grill_me'] = true;
                $report['grill_question'] = [
                    'question' => trim($question),
                    'options' => $options,
                    'asked_at' => $now,
                ];
                if ($newStatus === null || $newStatus === '') {
                    $report['status'] = 'needs_review';
                    $report['resolved_at'] = null;
                }
            }

            $report['updated_at'] = $now;
            $reports[$foundIndex] = $report;

            return [$reports, $report];
        });

        if ($updated === null) {
            return $this->failWithMessage("No se encontró el reporte '{$id}'.");
        }

        $this->outputJson($updated);

        return self::SUCCESS;
    }

    private function outputJson(mixed $data): void
    {
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->line($encoded !== false ? $encoded : '[]');
    }

    private function failWithMessage(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
