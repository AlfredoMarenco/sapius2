<?php

namespace App\Services\Communications;

use App\Models\Communications\CommunicationVisualSetting;
use App\Traits\SanitizesRichHtml;
use Illuminate\Support\Str;
use Throwable;

class EmailHtmlRendererService
{
    use SanitizesRichHtml;

    public function getSharedVisualSettings(): CommunicationVisualSetting
    {
        try {
            app(CommunicationsStorageService::class)->ensureStorageReady();

            return CommunicationVisualSetting::firstOrCreate(
                ['id' => 1],
                CommunicationsStorageService::defaultVisualAttributes()
            );
        } catch (Throwable) {
            return new CommunicationVisualSetting(CommunicationsStorageService::defaultVisualAttributes());
        }
    }

    /**
     * @return array<int, array{key: string, label: string, source: string, required: bool}>
     */
    public static function builtInVariables(): array
    {
        return [
            ['key' => 'nombre', 'label' => 'Nombre completo del alumno', 'source' => 'student', 'required' => true],
            ['key' => 'primer_nombre', 'label' => 'Primer nombre', 'source' => 'student', 'required' => false],
            ['key' => 'apellidos', 'label' => 'Apellidos', 'source' => 'student', 'required' => false],
            ['key' => 'correo', 'label' => 'Correo electrónico', 'source' => 'student', 'required' => true],
            ['key' => 'usuario', 'label' => 'Usuario de acceso', 'source' => 'student', 'required' => false],
            ['key' => 'telefono', 'label' => 'Teléfono', 'source' => 'student', 'required' => false],
            ['key' => 'folio', 'label' => 'Folio CENEVAL', 'source' => 'student', 'required' => false],
            ['key' => 'universidad', 'label' => 'Universidad de procedencia', 'source' => 'student', 'required' => false],
            ['key' => 'especialidad', 'label' => 'Especialidad / Área', 'source' => 'student', 'required' => false],
            ['key' => 'fecha_sustentacion', 'label' => 'Fecha de sustentación', 'source' => 'student', 'required' => false],
            ['key' => 'curso', 'label' => 'Curso / Cohorte inscrita', 'source' => 'student', 'required' => false],
            ['key' => 'fecha_actual', 'label' => 'Fecha actual', 'source' => 'student', 'required' => false],
        ];
    }

    public static function normalizeVariableKey(string $raw): string
    {
        $key = Str::slug(trim($raw), '_');
        $synonyms = [
            'nombre_del_alumno' => 'nombre',
            'nombre_completo' => 'nombre',
            'alumno' => 'nombre',
            'estudiante' => 'nombre',
            'email' => 'correo',
            'correo_electronico' => 'correo',
            'username' => 'usuario',
            'celular' => 'telefono',
            'whatsapp' => 'telefono',
            'programa' => 'curso',
            'cohorte' => 'curso',
            'fecha' => 'fecha_actual',
        ];

        return $synonyms[$key] ?? $key;
    }

    public function normalizePlaceholders(string $text): string
    {
        // Normalize {{var}}
        $normalized = (string) preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_áéíóúñÁÉÍÓÚÑ ]{1,40})\s*\}\}/u',
            static fn (array $m): string => '{{'.self::normalizeVariableKey($m[1]).'}}',
            $text
        );

        // Normalize single-brace {var} outside style blocks
        $normalized = (string) preg_replace_callback(
            '/(?<!\{)\{\s*([a-zA-Z0-9_áéíóúñÁÉÍÓÚÑ ]{2,35})\s*\}(?!\})/u',
            static function (array $m): string {
                $key = self::normalizeVariableKey($m[1]);

                return $key !== '' ? '{{'.$key.'}}' : $m[0];
            },
            $normalized
        );

        // Normalize [var] (not followed by '(' like markdown links)
        $normalized = (string) preg_replace_callback(
            '/\[\s*([a-zA-Z0-9_áéíóúñÁÉÍÓÚÑ ]{2,35})\s*\](?!\()/u',
            static function (array $m): string {
                $key = self::normalizeVariableKey($m[1]);

                return $key !== '' ? '{{'.$key.'}}' : $m[0];
            },
            $normalized
        );

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $existingDefs
     * @return array<int, array{key: string, label: string, source: string, required: bool, default_value?: string}>
     */
    public function syncVariableDefinitions(string $subject, string $bodyHtml, ?array $existingDefs = null): array
    {
        $combined = $subject."\n".$bodyHtml;
        preg_match_all('/\{\{([a-z0-9_]+)\}\}/', $combined, $matches);
        $keys = array_values(array_unique($matches[1] ?? []));

        $builtInMap = [];
        foreach (self::builtInVariables() as $item) {
            $builtInMap[$item['key']] = $item;
        }

        $existingMap = [];
        if (is_array($existingDefs)) {
            foreach ($existingDefs as $def) {
                if (is_array($def) && ! empty($def['key'])) {
                    $existingMap[(string) $def['key']] = $def;
                }
            }
        }

        $result = [];
        foreach ($keys as $key) {
            $existing = $existingMap[$key] ?? null;
            $builtIn = $builtInMap[$key] ?? null;

            $label = is_array($existing) && ! empty($existing['label'])
                ? (string) $existing['label']
                : ($builtIn['label'] ?? Str::title(str_replace('_', ' ', $key)));

            $source = $builtIn ? 'student' : 'custom';
            $required = is_array($existing) && array_key_exists('required', $existing)
                ? (bool) $existing['required']
                : ($builtIn ? $builtIn['required'] : true);

            $entry = [
                'key' => $key,
                'label' => $label,
                'source' => $source,
                'required' => $required,
            ];

            if (is_array($existing) && isset($existing['default_value']) && $existing['default_value'] !== '') {
                $entry['default_value'] = (string) $existing['default_value'];
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $variableDefs
     * @return array{subject: string, inner_html: string, full_html: string, missing_variables: array<int, string>}
     */
    public function renderFullEmail(
        string $subject,
        string $bodyHtml,
        array $values,
        CommunicationVisualSetting $visual,
        array $variableDefs = []
    ): array {
        $cleanBody = $this->sanitizeRichHtml($bodyHtml) ?? '';
        $cleanSignature = $this->sanitizeRichHtml($visual->signature_html) ?? '';
        $cleanFooter = $this->sanitizeRichHtml($visual->footer_html) ?? '';

        $missing = [];
        foreach ($variableDefs as $def) {
            $key = (string) ($def['key'] ?? '');
            $isReq = (bool) ($def['required'] ?? false);
            if ($key !== '' && $isReq) {
                $val = trim((string) ($values[$key] ?? $def['default_value'] ?? ''));
                if ($val === '') {
                    $missing[] = $key;
                }
            }
        }

        $replacePlain = static function (string $text) use ($values): string {
            return (string) preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/', static function (array $m) use ($values): string {
                $k = $m[1];
                if (array_key_exists($k, $values) && trim((string) $values[$k]) !== '') {
                    return trim((string) $values[$k]);
                }

                return $m[0];
            }, $text);
        };

        $replaceHtml = static function (string $html) use ($values): string {
            return (string) preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/', static function (array $m) use ($values): string {
                $k = $m[1];
                if (array_key_exists($k, $values) && trim((string) $values[$k]) !== '') {
                    return e(trim((string) $values[$k]));
                }

                return $m[0];
            }, $html);
        };

        $renderedSubject = $replacePlain($subject);
        $renderedBody = $replaceHtml($cleanBody);
        $renderedSignature = $replaceHtml($cleanSignature);
        $renderedFooter = $replaceHtml($cleanFooter);

        // Also check if any unreplaced {{key}} remains in subject or body
        preg_match_all('/\{\{([a-z0-9_]+)\}\}/', $renderedSubject."\n".$renderedBody, $leftover);
        foreach ($leftover[1] ?? [] as $k) {
            if (! in_array($k, $missing, true)) {
                $missing[] = $k;
            }
        }

        $primary = $visual->primary_color ?: '#101E33';
        $accent = $visual->accent_color ?: '#FF6B52';
        $bg = $visual->background_color ?: '#F4F6FA';
        $surface = $visual->surface_color ?: '#FFFFFF';
        $text = $visual->text_color ?: '#1E293B';
        $font = $visual->font_family ?: "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif";

        $logoUrl = $this->toAbsoluteUrl($visual->logo_url);
        $bannerUrl = $this->toAbsoluteUrl($visual->banner_image_url);

        $styledBody = $this->applyEmailInlineStyles($renderedBody, $primary, $accent, $text);
        $styledSignature = $this->applyEmailInlineStyles($renderedSignature, $primary, $accent, $text);
        $styledFooter = $this->applyEmailInlineStyles($renderedFooter, '#FFFFFF', $accent, '#CBD5E1');

        $accentBarHtml = $visual->show_accent_bar
            ? "<tr><td style=\"height:5px;background-color:{$accent};background-image:linear-gradient(90deg, {$accent} 0%, #FF8E75 55%, #CFE4FF 100%);font-size:0;line-height:0;\">&nbsp;</td></tr>"
            : '';

        $badgeHtml = ($visual->show_header_badge && trim((string) $visual->header_badge_text) !== '')
            ? '<div style="margin-top:10px;"><span style="display:inline-block;padding:4px 14px;border-radius:999px;background-color:'.$accent.';color:#FFFFFF;font-size:11px;font-weight:700;letter-spacing:0.4px;text-transform:uppercase;">'.e((string) $visual->header_badge_text).'</span></div>'
            : '';

        $logoHtml = $logoUrl
            ? '<img src="'.e($logoUrl).'" alt="'.e($visual->header_title ?: 'Sapius').'" style="max-height:42px;width:auto;display:inline-block;border:0;outline:none;text-decoration:none;" />'
            : '<span style="font-size:22px;font-weight:800;color:#FFFFFF;letter-spacing:-0.5px;">'.e($visual->header_title ?: 'SAPIUS').'</span>';

        $subtitleHtml = trim((string) $visual->header_subtitle) !== ''
            ? '<p style="margin:6px 0 0 0;font-size:13px;color:#CFE4FF;line-height:1.4;">'.e((string) $visual->header_subtitle).'</p>'
            : '';

        $bannerHtml = $bannerUrl
            ? '<tr><td style="padding:0;"><img src="'.e($bannerUrl).'" alt="Banner" style="width:100%;max-width:600px;height:auto;display:block;border:0;" /></td></tr>'
            : '';

        $signatureBlock = $styledSignature !== ''
            ? "<div style=\"margin-top:24px;padding-top:18px;border-top:1px solid #E2E8F0;font-size:14px;line-height:1.6;color:{$text};\">{$styledSignature}</div>"
            : '';

        $footerBlock = $styledFooter !== ''
            ? "<tr><td style=\"padding:22px 28px;background-color:{$primary};background-image:linear-gradient(180deg, {$primary} 0%, #0B1524 100%);text-align:center;font-size:12px;line-height:1.55;color:#CBD5E1;\"><div style=\"color:{$accent};font-family:monospace;font-size:12px;letter-spacing:6px;font-weight:700;margin-bottom:8px;\">+ + + +</div><div style=\"font-size:12px;font-weight:700;color:#FFFFFF;margin-bottom:6px;\">“Tu formación, nuestra pasión”</div>{$styledFooter}</td></tr>"
            : '';

        $plusGrid = "<div style=\"color:{$accent};opacity:0.65;font-family:monospace;font-size:11px;line-height:1.25;letter-spacing:5px;font-weight:700;\">+ + +<br>+ + +</div>";

        $fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$renderedSubject}</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
@media only screen and (max-width: 620px) {
    .sapius-container { width: 100% !important; }
    .sapius-pad { padding: 20px 18px !important; }
    .sapius-plus-col { display: none !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background-color:{$bg};font-family:{$font};color:{$text};-webkit-font-smoothing:antialiased;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{$bg};background-image:linear-gradient(135deg, #E6F0FF 0%, {$bg} 50%, #FFEAE2 100%);width:100%;">
    <tr>
        <td align="center" style="padding:28px 12px;">
            <table role="presentation" class="sapius-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:{$surface};border-radius:20px;overflow:hidden;border:1px solid #FFD4C8;box-shadow:0 14px 34px -14px rgba(16,30,51,0.14);">
                {$accentBarHtml}
                <tr>
                    <td class="sapius-pad" style="padding:24px 28px;background-color:{$primary};background-image:linear-gradient(135deg, {$primary} 0%, #192B47 100%);text-align:center;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td class="sapius-plus-col" width="64" align="left" valign="middle">{$plusGrid}</td>
                                <td align="center" valign="middle">
                                    {$logoHtml}
                                    {$subtitleHtml}
                                    {$badgeHtml}
                                </td>
                                <td class="sapius-plus-col" width="64" align="right" valign="middle">{$plusGrid}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                {$bannerHtml}
                <tr>
                    <td style="height:6px;background-color:#FFF4F0;background-image:linear-gradient(90deg, #CFE4FF 0%, #FFF7F4 50%, #FFD9CE 100%);font-size:0;line-height:0;">&nbsp;</td>
                </tr>
                <tr>
                    <td class="sapius-pad" style="padding:28px;font-size:15px;line-height:1.65;color:{$text};">
                        {$styledBody}
                        {$signatureBlock}
                    </td>
                </tr>
                {$footerBlock}
            </table>
        </td>
    </tr>
</table>
</body>
</html>
HTML;

        return [
            'subject' => $renderedSubject,
            'inner_html' => $renderedBody,
            'full_html' => $fullHtml,
            'missing_variables' => $missing,
        ];
    }

    /**
     * @return array{configured: bool, mailer: string, from_address: ?string, from_name: ?string, message: string}
     */
    public function mailServiceStatus(): array
    {
        $mailer = (string) config('mail.default', 'log');
        $fromAddress = config('mail.from.address');
        $fromName = config('mail.from.name');
        $smtpHost = config('mail.mailers.smtp.host');

        $configured = match ($mailer) {
            'smtp' => ! empty($smtpHost) && ! empty($fromAddress),
            'sendmail', 'ses', 'postmark', 'resend' => ! empty($fromAddress),
            default => false,
        };

        $message = $configured
            ? "Servicio de correo activo ({$mailer}) desde {$fromAddress}."
            : "El servicio de correo del servidor está en modo '{$mailer}' o sin remitente/SMTP configurado. Puedes guardar borradores, copiar o descargar HTML.";

        return [
            'configured' => $configured,
            'mailer' => $mailer,
            'from_address' => is_string($fromAddress) ? $fromAddress : null,
            'from_name' => is_string($fromName) ? $fromName : null,
            'message' => $message,
        ];
    }

    protected function toAbsoluteUrl(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $trimmed = trim($url);
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        $base = rtrim((string) config('app.url', ''), '/');
        if ($base === '') {
            return $trimmed;
        }

        return $base.'/'.ltrim($trimmed, '/');
    }

    protected function applyEmailInlineStyles(string $html, string $primary, string $accent, string $textColor): string
    {
        if (trim($html) === '') {
            return '';
        }

        // Convert centered single-link paragraphs into Sapius pill buttons
        $html = (string) preg_replace_callback(
            '/<p\s+style="[^"]*text-align:\s*center[^"]*"\s*>\s*<a\s+([^>]*?)>(.*?)<\/a>\s*<\/p>/is',
            static function (array $m) use ($accent): string {
                $attrs = preg_replace('/\s*style\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $m[1]) ?? $m[1];

                return '<p style="margin:24px 0;text-align:center;"><a style="display:inline-block;padding:13px 30px;border-radius:999px;background-color:'.$accent.';color:#FFFFFF !important;font-weight:700;font-size:14px;line-height:1.2;text-decoration:none;box-shadow:0 8px 18px -6px rgba(255,107,82,0.5);" '.trim($attrs).'>'.$m[2].'</a></p>';
            },
            $html
        );

        $replacements = [
            '/<p(?![^>]*\bstyle=)(\s|>)/i' => '<p style="margin:0 0 14px 0;line-height:1.65;color:'.$textColor.';"$1',
            '/<h2(?![^>]*\bstyle=)(\s|>)/i' => '<h2 style="margin:20px 0 10px 0;font-size:20px;font-weight:800;color:'.$primary.';line-height:1.25;letter-spacing:-0.3px;"$1',
            '/<h3(?![^>]*\bstyle=)(\s|>)/i' => '<h3 style="margin:16px 0 8px 0;font-size:16px;font-weight:800;color:'.$primary.';line-height:1.35;"$1',
            '/<ul(?![^>]*\bstyle=)(\s|>)/i' => '<ul style="margin:0 0 14px 0;padding-left:22px;color:'.$textColor.';"$1',
            '/<ol(?![^>]*\bstyle=)(\s|>)/i' => '<ol style="margin:0 0 14px 0;padding-left:22px;color:'.$textColor.';"$1',
            '/<li(?![^>]*\bstyle=)(\s|>)/i' => '<li style="margin:0 0 6px 0;line-height:1.55;"$1',
            '/<a(?![^>]*\bstyle=)(\s)/i' => '<a style="color:'.$accent.';font-weight:600;text-decoration:underline;"$1',
            '/<blockquote(?![^>]*\bstyle=)(\s|>)/i' => '<blockquote style="margin:16px 0;padding:14px 18px;border-left:4px solid '.$accent.';background-color:#FFF6F3;border-radius:12px;color:'.$primary.';"$1',
            '/<table(?![^>]*\bstyle=)(\s|>)/i' => '<table style="width:100%;border-collapse:collapse;margin:14px 0;"$1',
            '/<th(?![^>]*\bstyle=)(\s|>)/i' => '<th style="border:1px solid #CBD5E1;padding:8px 10px;background-color:#F1F5F9;text-align:left;font-size:13px;"$1',
            '/<td(?![^>]*\bstyle=)(\s|>)/i' => '<td style="border:1px solid #CBD5E1;padding:8px 10px;font-size:13px;"$1',
        ];

        return (string) preg_replace(array_keys($replacements), array_values($replacements), $html);
    }
}
