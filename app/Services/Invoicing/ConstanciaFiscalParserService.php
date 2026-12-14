<?php

namespace App\Services\Invoicing;

use App\Support\SatCatalogs;

class ConstanciaFiscalParserService
{
    /**
     * Parse a SAT Constancia de Situación Fiscal PDF file and extract CFDI 4.0 fields.
     *
     * @return array{
     *     detected: bool,
     *     rfc: ?string,
     *     person_type: ?string,
     *     legal_name: ?string,
     *     postal_code: ?string,
     *     tax_regime: ?string,
     *     warnings: array<int, string>
     * }
     */
    public function parsePdf(string $absolutePath): array
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return [
                'detected' => false,
                'rfc' => null,
                'person_type' => null,
                'legal_name' => null,
                'postal_code' => null,
                'tax_regime' => null,
                'warnings' => ['No se pudo leer el archivo PDF subido.'],
            ];
        }

        $raw = (string) @file_get_contents($absolutePath);
        $text = $this->extractTextFromPdfBinary($raw);

        return $this->parseText($text);
    }

    /**
     * Parse plain text extracted from a SAT Constancia de Situación Fiscal.
     *
     * @return array{
     *     detected: bool,
     *     rfc: ?string,
     *     person_type: ?string,
     *     legal_name: ?string,
     *     postal_code: ?string,
     *     tax_regime: ?string,
     *     warnings: array<int, string>
     * }
     */
    public function parseText(string $text): array
    {
        $cleanText = preg_replace('/\r\n|\r/', "\n", $text) ?? $text;
        $cleanText = preg_replace('/[ \t]+/', ' ', $cleanText) ?? $cleanText;

        $warnings = [];
        if (trim($cleanText) === '') {
            return [
                'detected' => false,
                'rfc' => null,
                'person_type' => null,
                'legal_name' => null,
                'postal_code' => null,
                'tax_regime' => null,
                'warnings' => ['El PDF no contiene texto seleccionable (puede ser una imagen escaneada). Completa los campos manualmente.'],
            ];
        }

        $rfc = $this->extractRfc($cleanText);
        $personType = $rfc ? SatCatalogs::detectPersonTypeFromRfc($rfc) : null;
        $legalName = $this->extractLegalName($cleanText, $rfc, $personType);
        $postalCode = $this->extractPostalCode($cleanText);
        $taxRegime = $this->extractTaxRegime($cleanText, $personType);

        if (! $rfc) {
            $warnings[] = 'No se detectó el RFC automáticamente.';
        }
        if (! $legalName) {
            $warnings[] = 'No se detectó el Nombre o Razón Social automáticamente.';
        }
        if (! $postalCode) {
            $warnings[] = 'No se detectó el Código Postal fiscal.';
        }
        if (! $taxRegime) {
            $warnings[] = 'No se detectó el Régimen Fiscal; selecciónalo de la lista.';
        }

        return [
            'detected' => (bool) ($rfc || $legalName || $postalCode || $taxRegime),
            'rfc' => $rfc,
            'person_type' => $personType,
            'legal_name' => $legalName,
            'postal_code' => $postalCode,
            'tax_regime' => $taxRegime,
            'warnings' => $warnings,
        ];
    }

    protected function extractRfc(string $text): ?string
    {
        if (preg_match('/RFC\s*[:\-]?\s*([A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3})/iu', $text, $m)) {
            $candidate = SatCatalogs::normalizeRfc($m[1]);
            if ($candidate !== 'SAT970701NN3' && SatCatalogs::isValidRfc($candidate)) {
                return $candidate;
            }
        }

        if (preg_match_all('/\b([A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3})\b/u', mb_strtoupper($text, 'UTF-8'), $matches)) {
            foreach ($matches[1] as $rawCandidate) {
                $candidate = SatCatalogs::normalizeRfc($rawCandidate);
                if ($candidate !== 'SAT970701NN3' && SatCatalogs::isValidRfc($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    protected function extractLegalName(string $text, ?string $rfc, ?string $personType): ?string
    {
        if ($personType === 'moral') {
            if (preg_match('/Denominaci[oó]n\s*\/\s*Raz[oó]n\s*Social\s*[:\-]?\s*([^\n]+)/iu', $text, $m)) {
                return SatCatalogs::normalizeLegalName($m[1], $rfc);
            }
        }

        $nombre = null;
        $primerApellido = null;
        $segundoApellido = null;

        if (preg_match('/Nombre\s*\(s\)\s*[:\-]?\s*([^\n]+)/iu', $text, $m)) {
            $nombre = trim($m[1]);
        }
        if (preg_match('/Primer\s+Apellido\s*[:\-]?\s*([^\n]+)/iu', $text, $m)) {
            $primerApellido = trim($m[1]);
        }
        if (preg_match('/Segundo\s+Apellido\s*[:\-]?\s*([^\n]+)/iu', $text, $m)) {
            $segundoApellido = trim($m[1]);
        }

        $parts = array_filter([$nombre, $primerApellido, $segundoApellido], fn ($v) => $v !== null && $v !== '');
        if ($parts !== []) {
            return SatCatalogs::normalizeLegalName(implode(' ', $parts), $rfc);
        }

        if (preg_match('/Denominaci[oó]n\s*\/\s*Raz[oó]n\s*Social\s*[:\-]?\s*([^\n]+)/iu', $text, $m)) {
            return SatCatalogs::normalizeLegalName($m[1], $rfc);
        }

        return null;
    }

    protected function extractPostalCode(string $text): ?string
    {
        if (preg_match('/C[oó]digo\s+Postal\s*[:\-]?\s*(\d{5})\b/iu', $text, $m)) {
            return $m[1];
        }

        if (preg_match('/\bC\.?\s*P\.?\s*[:\-]?\s*(\d{5})\b/iu', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    protected function extractTaxRegime(string $text, ?string $personType): ?string
    {
        $normalized = mb_strtolower($text, 'UTF-8');

        $keywordMap = [
            '626' => ['simplificado de confianza', 'resico'],
            '612' => ['actividades empresariales y profesionales'],
            '605' => ['sueldos y salarios'],
            '606' => ['arrendamiento'],
            '601' => ['general de ley personas morales'],
            '603' => ['fines no lucrativos'],
            '616' => ['sin obligaciones fiscales'],
            '625' => ['plataformas tecnológicas', 'plataformas tecnologicas'],
            '621' => ['incorporación fiscal', 'incorporacion fiscal'],
            '608' => ['demás ingresos', 'demas ingresos'],
            '614' => ['ingresos por intereses'],
            '611' => ['ingresos por dividendos'],
            '622' => ['agrícolas, ganaderas', 'agricolas, ganaderas'],
        ];

        foreach ($keywordMap as $code => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($normalized, $kw)) {
                    $meta = SatCatalogs::REGIMENES_FISCALES[$code] ?? null;
                    if ($meta && $personType === 'moral' && ! $meta['moral']) {
                        continue;
                    }
                    if ($meta && $personType === 'fisica' && ! $meta['fisica']) {
                        continue;
                    }

                    return (string) $code;
                }
            }
        }

        if (preg_match('/\b(601|603|605|606|607|608|610|611|612|614|615|616|620|621|622|623|624|625|626)\b/', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    protected function extractTextFromPdfBinary(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        $chunks = [];

        // If plain text operators exist outside compressed streams
        $chunks[] = $this->extractPdfTextOperators($raw);

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            foreach ($streams[1] as $streamData) {
                $decoded = @gzuncompress($streamData);
                if ($decoded === false) {
                    $decoded = @gzinflate($streamData);
                }
                if ($decoded === false && strlen($streamData) > 2) {
                    $decoded = @gzinflate(substr($streamData, 2));
                }
                if (is_string($decoded) && $decoded !== '') {
                    $chunks[] = $this->extractPdfTextOperators($decoded);
                }
            }
        }

        return implode("\n", array_filter($chunks));
    }

    protected function extractPdfTextOperators(string $content): string
    {
        $lines = [];

        if (preg_match_all('/\(([^()]*)\)\s*Tj/s', $content, $matches)) {
            foreach ($matches[1] as $rawStr) {
                $lines[] = $this->unescapePdfString($rawStr);
            }
        }

        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $tjMatches)) {
            foreach ($tjMatches[1] as $arrayBody) {
                if (preg_match_all('/\(([^()]*)\)/s', $arrayBody, $inner)) {
                    $lines[] = implode('', array_map([$this, 'unescapePdfString'], $inner[1]));
                }
            }
        }

        return implode("\n", array_filter($lines, fn ($l) => trim($l) !== ''));
    }

    protected function unescapePdfString(string $str): string
    {
        $str = str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", "\t"], $str);

        if (! mb_check_encoding($str, 'UTF-8')) {
            $converted = @mb_convert_encoding($str, 'UTF-8', 'Windows-1252');
            if (is_string($converted)) {
                return $converted;
            }
        }

        return $str;
    }
}
