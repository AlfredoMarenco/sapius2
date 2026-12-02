<?php

namespace App\Support;

use App\Models\UserStrikeHistory;

class StrikeDetails
{
    public const LEGACY_FEEDBACK_NOTE = 'se tocaron teclas prohibidas en la retro y es un bloqueo grabe';

    /**
     * Encode structured strike details into JSON for `user_strike_histories.details` (TEXT).
     */
    public static function encode(array $data): string
    {
        $feedbackMode = (bool) ($data['feedback_mode'] ?? false);
        $graveBlock = (bool) ($data['grave_block'] ?? $feedbackMode);

        $modifiers = [];
        if (is_array($data['modifiers'] ?? null)) {
            foreach ($data['modifiers'] as $mod) {
                $cleanMod = self::clean($mod, 24);
                if ($cleanMod !== null && ! in_array($cleanMod, $modifiers, true)) {
                    $modifiers[] = $cleanMod;
                }
            }
        }

        $payload = [
            'v' => 2,
            'summary' => self::clean($data['summary'] ?? null, 250) ?? self::clean($data['action'] ?? null, 190) ?? 'Actividad sospechosa',
            'key' => self::clean($data['key'] ?? null, 40),
            'code' => self::clean($data['code'] ?? null, 40),
            'combo' => self::clean($data['combo'] ?? null, 80),
            'modifiers' => $modifiers,
            'event_type' => self::clean($data['event_type'] ?? null, 30),
            'screen' => self::clean($data['screen'] ?? null, 120),
            'screen_type' => self::clean($data['screen_type'] ?? null, 40),
            'course' => self::clean($data['course'] ?? null, 180),
            'resource' => self::clean($data['resource'] ?? null, 180),
            'location_detail' => self::clean($data['location_detail'] ?? null, 120),
            'url' => self::clean($data['url'] ?? null, 300),
            'points' => isset($data['points']) ? (int) $data['points'] : null,
            'total_strikes' => isset($data['total_strikes']) ? (int) $data['total_strikes'] : null,
            'feedback_mode' => $feedbackMode,
            'grave_block' => $graveBlock,
            'source' => self::clean($data['source'] ?? 'v2', 20) ?? 'v2',
            'client' => self::clean($data['client'] ?? null, 20),
            'os' => self::clean($data['os'] ?? null, 20),
        ];

        if ($graveBlock) {
            $payload['legacy_note'] = self::LEGACY_FEEDBACK_NOTE;
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($encoded) ? $encoded : ($payload['summary'] ?? 'Actividad sospechosa');
    }

    /**
     * Decode structured JSON v2 or legacy plain-text details into a normalized array.
     */
    public static function decode(?string $raw, ?string $action = null): array
    {
        $rawText = trim((string) $raw);
        $decoded = null;

        if ($rawText !== '' && str_starts_with($rawText, '{')) {
            $candidate = json_decode($rawText, true);
            if (is_array($candidate) && (int) ($candidate['v'] ?? 0) === 2) {
                $decoded = $candidate;
            }
        }

        if ($decoded !== null) {
            $feedbackMode = (bool) ($decoded['feedback_mode'] ?? false);
            $graveBlock = (bool) ($decoded['grave_block'] ?? $feedbackMode);

            return [
                'is_structured' => true,
                'summary' => self::clean($decoded['summary'] ?? null, 250) ?? self::clean($action, 190) ?? 'Actividad sospechosa',
                'key' => self::clean($decoded['key'] ?? null, 40),
                'code' => self::clean($decoded['code'] ?? null, 40),
                'combo' => self::clean($decoded['combo'] ?? null, 80) ?? self::inferCombo($action, $rawText),
                'modifiers' => is_array($decoded['modifiers'] ?? null) ? array_values($decoded['modifiers']) : [],
                'event_type' => self::clean($decoded['event_type'] ?? null, 30),
                'screen' => self::clean($decoded['screen'] ?? null, 120),
                'screen_type' => self::clean($decoded['screen_type'] ?? null, 40),
                'course' => self::clean($decoded['course'] ?? null, 180),
                'resource' => self::clean($decoded['resource'] ?? null, 180),
                'location_detail' => self::clean($decoded['location_detail'] ?? null, 120),
                'url' => self::clean($decoded['url'] ?? null, 300),
                'points' => isset($decoded['points']) ? (int) $decoded['points'] : null,
                'total_strikes' => isset($decoded['total_strikes']) ? (int) $decoded['total_strikes'] : null,
                'feedback_mode' => $feedbackMode,
                'grave_block' => $graveBlock,
                'source' => self::clean($decoded['source'] ?? null, 20),
                'client' => self::clean($decoded['client'] ?? null, 20),
                'os' => self::clean($decoded['os'] ?? null, 20),
                'raw_details' => $rawText,
            ];
        }

        $isLegacyGrave = $rawText !== '' && stripos($rawText, 'retro') !== false && stripos($rawText, 'grabe') !== false;
        $legacyPoints = null;
        if (preg_match('/Points:\s*(\d+)/i', $rawText, $m)) {
            $legacyPoints = (int) $m[1];
        } elseif ($isLegacyGrave) {
            $legacyPoints = 100;
        }

        return [
            'is_structured' => false,
            'summary' => $rawText !== '' ? $rawText : (self::clean($action, 190) ?? 'Actividad sospechosa'),
            'key' => null,
            'code' => null,
            'combo' => self::inferCombo($action, $rawText),
            'modifiers' => [],
            'event_type' => null,
            'screen' => $isLegacyGrave ? 'Retroalimentación de Simulador' : null,
            'screen_type' => $isLegacyGrave ? 'feedback' : null,
            'course' => null,
            'resource' => null,
            'location_detail' => null,
            'url' => null,
            'points' => $legacyPoints,
            'total_strikes' => null,
            'feedback_mode' => $isLegacyGrave,
            'grave_block' => $isLegacyGrave,
            'source' => null,
            'client' => null,
            'os' => null,
            'raw_details' => $rawText,
        ];
    }

    public static function formatForAdmin(UserStrikeHistory $record): array
    {
        $decoded = self::decode($record->details, $record->action);

        return array_merge($decoded, [
            'id' => $record->id,
            'action' => (string) $record->action,
            'created_at' => $record->created_at?->toIso8601String(),
            'created_at_formatted' => $record->created_at?->format('d/m/Y H:i:s'),
        ]);
    }

    public static function formatForStudent(UserStrikeHistory $record): array
    {
        $decoded = self::decode($record->details, $record->action);

        return [
            'id' => $record->id,
            'action' => (string) $record->action,
            'created_at' => $record->created_at?->toIso8601String(),
            'summary' => $decoded['summary'],
            'combo' => $decoded['combo'],
            'screen' => $decoded['screen'],
            'course' => $decoded['course'],
            'resource' => $decoded['resource'],
            'feedback_mode' => $decoded['feedback_mode'],
            'grave_block' => $decoded['grave_block'],
        ];
    }

    public static function buildReadableReason(array $decoded): string
    {
        $parts = [];
        if (! empty($decoded['summary'])) {
            $parts[] = $decoded['summary'];
        }
        if (! empty($decoded['combo'])) {
            $parts[] = 'Tecla: '.$decoded['combo'];
        }
        $where = array_filter([
            $decoded['screen'] ?? null,
            $decoded['course'] ?? null,
            $decoded['resource'] ?? null,
            $decoded['location_detail'] ?? null,
        ]);
        if ($where !== []) {
            $parts[] = 'Ubicación: '.implode(' · ', $where);
        }

        return implode(' | ', $parts);
    }

    private static function clean(mixed $value, int $maxLength): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        $str = trim(strip_tags((string) $value));
        if ($str === '') {
            return null;
        }

        return mb_substr($str, 0, $maxLength);
    }

    private static function inferCombo(?string $action, ?string $rawText): ?string
    {
        $act = strtolower(trim((string) $action));
        $raw = strtolower(trim((string) $rawText));

        if ($act === 'right click' || str_contains($raw, 'clic derecho')) {
            return 'Clic Derecho';
        }
        if ($act === 'f12' || str_contains($raw, 'f12')) {
            return 'F12';
        }
        if ($act === 'devtools' || str_contains($raw, 'inspeccionar')) {
            return 'Ctrl + Shift + I/J/C';
        }
        if (str_contains($act, 'printscreen') || str_contains($raw, 'imprpant') || str_contains($raw, 'printscreen')) {
            return 'ImprPant';
        }
        if ($act === 'snipping tool' || str_contains($raw, 'recorte')) {
            return 'Win + Shift + S';
        }
        if ($act === 'mac screenshot') {
            return 'Cmd + Shift + 3/4/5';
        }
        if ($act === 'copy' || str_contains($raw, 'ctrl+c')) {
            return 'Ctrl + C';
        }
        if ($act === 'paste' || str_contains($raw, 'ctrl+v')) {
            return 'Ctrl + V';
        }
        if ($act === 'cut' || str_contains($raw, 'ctrl+x')) {
            return 'Ctrl + X';
        }
        if ($act === 'save' || str_contains($raw, 'ctrl+s')) {
            return 'Ctrl + S';
        }
        if ($act === 'view source' || str_contains($raw, 'ctrl+u')) {
            return 'Ctrl + U';
        }
        if ($act === 'shortcut print' || str_contains($raw, 'ctrl+p')) {
            return 'Ctrl + P';
        }
        if ($act === 'shift') {
            return 'Shift';
        }

        return null;
    }
}
