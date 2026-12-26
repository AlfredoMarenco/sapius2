<?php

namespace App\Traits;

trait SanitizesRichHtml
{
    /**
     * Sanitize rich HTML input by removing unsafe tags, inline event handlers,
     * and dangerous URI schemes while preserving safe inline base64 images.
     */
    protected function sanitizeRichHtml(?string $html, bool $nullIfEmpty = false): ?string
    {
        if ($html === null) {
            return null;
        }

        $clean = $html;

        // Remove unsafe paired container elements and their inner contents
        $clean = (string) preg_replace(
            '/<\s*(script|iframe|object|embed|applet|form|style|svg|math)\b[^>]*>.*?<\s*\/\s*\1\s*>/is',
            '',
            $clean
        );

        // Remove any remaining unsafe standalone or unclosed tags
        $clean = (string) preg_replace(
            '/<\s*\/?\s*(script|iframe|object|embed|applet|form|meta|link|base|style|svg|math)\b[^>]*>/is',
            '',
            $clean
        );

        // Remove inline event handlers (onClick, onError, etc.) and iframe srcdoc (even separated by '/')
        $clean = (string) preg_replace(
            '/[\s\/]+(?:on[a-z]+|srcdoc)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/is',
            '',
            $clean
        );

        // Decode HTML entities before checking dangerous URI schemes on href/xlink:href/src
        $clean = (string) preg_replace_callback(
            '/\b(href|xlink:href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/is',
            function (array $m): string {
                $attr = strtolower($m[1]);
                $val = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
                $decoded = trim(html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($decoded)) ?? '';

                if ($attr === 'src') {
                    if (
                        str_starts_with($normalized, 'javascript:')
                        || str_starts_with($normalized, 'vbscript:')
                        || (str_starts_with($normalized, 'data:') && ! preg_match('/^data:image\/(?:png|jpeg|jpg|gif|webp);base64,/i', $decoded))
                    ) {
                        return 'src="#"';
                    }
                } else {
                    if (
                        str_starts_with($normalized, 'javascript:')
                        || str_starts_with($normalized, 'vbscript:')
                        || str_starts_with($normalized, 'data:')
                    ) {
                        return "{$attr}=\"#\"";
                    }
                }

                return $m[0];
            },
            $clean
        );

        $clean = trim($clean);

        if ($nullIfEmpty) {
            $hasMeaningfulMediaOrMath = (bool) preg_match('/<(?:img|table|hr)\b|\[math\]|\$\$|\\\\\(/i', $clean);
            if (! $hasMeaningfulMediaOrMath) {
                $plain = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $plain = str_replace(["\u{00A0}", "\r", "\n"], ' ', $plain);
                if (trim($plain) === '') {
                    return null;
                }
            }
        }

        return $clean;
    }
}
