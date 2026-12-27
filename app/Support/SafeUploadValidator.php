<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class SafeUploadValidator
{
    public static function containsExecutablePayload(string $raw): bool
    {
        return preg_match('/<\?(?:php|=|\s)/i', $raw) === 1
            || preg_match('/<\s*(?:script|iframe|object|embed|svg|html|body)\b/i', $raw) === 1
            || preg_match('/(?:javascript|vbscript)\s*:/i', $raw) === 1
            || preg_match('/\bon(?:load|error|click|mouseover|focus)\s*=/i', $raw) === 1
            || preg_match('/phar:\/\//i', $raw) === 1;
    }

    public static function storeSanitizedImage(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        string $field = 'image'
    ): string {
        [$cleanBytes, $ext] = self::sanitizeImageBytes($file, $field);
        $targetPath = trim($directory, '/').'/'.Str::random(40).'.'.$ext;
        Storage::disk($disk)->put($targetPath, $cleanBytes);

        return $targetPath;
    }

    public static function storeSanitizedImageToDirectory(
        UploadedFile $file,
        string $absoluteDir,
        string $field = 'foto'
    ): string {
        [$cleanBytes, $ext] = self::sanitizeImageBytes($file, $field);
        if (! is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0750, true);
        }

        $filename = Str::random(40).'.'.$ext;
        $fullPath = rtrim($absoluteDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$filename;
        file_put_contents($fullPath, $cleanBytes);
        @chmod($fullPath, 0640);

        return basename($filename);
    }

    public static function storeSanitizedDocumentOrImageToDirectory(
        UploadedFile $file,
        string $absoluteDir,
        string $field = 'documento'
    ): string {
        $realPath = $file->getRealPath();
        $raw = $realPath ? @file_get_contents($realPath) : false;

        if ($raw === false || $raw === '') {
            throw ValidationException::withMessages([
                $field => 'El archivo está vacío o no pudo leerse.',
            ]);
        }

        $info = @getimagesizefromstring($raw);
        if (
            is_array($info)
            && isset($info[2])
            && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
        ) {
            return self::storeSanitizedImageToDirectory($file, $absoluteDir, $field);
        }

        self::assertSafeOfficeOrPdf($file, ['pdf'], $field);

        if (! is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0750, true);
        }

        $filename = Str::random(40).'.pdf';
        $fullPath = rtrim($absoluteDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$filename;
        file_put_contents($fullPath, $raw);
        @chmod($fullPath, 0640);

        return basename($filename);
    }

    /**
     * @param  array<int, string>  $allowedExts
     */
    public static function assertSafeOfficeOrPdf(
        UploadedFile $file,
        array $allowedExts = ['pdf', 'doc', 'docx'],
        string $field = 'documento'
    ): void {
        $realPath = $file->getRealPath();
        $raw = $realPath ? @file_get_contents($realPath) : false;

        if ($raw === false || $raw === '') {
            throw ValidationException::withMessages([
                $field => 'El archivo adjunto está vacío o está dañado.',
            ]);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, $allowedExts, true)) {
            $guessed = strtolower((string) $file->guessExtension());
            if (in_array($guessed, $allowedExts, true)) {
                $ext = $guessed;
            }
        }

        if (! in_array($ext, $allowedExts, true)) {
            throw ValidationException::withMessages([
                $field => 'Tipo de archivo no permitido.',
            ]);
        }

        if ($ext === 'pdf') {
            $headerWindow = ltrim(substr($raw, 0, 1024), "\xEF\xBB\xBF\r\n\t ");
            if (
                ! str_starts_with($headerWindow, '%PDF-')
                || preg_match('/<\?php\b/i', $raw) === 1
                || preg_match('/phar:\/\//i', $raw) === 1
            ) {
                throw ValidationException::withMessages([
                    $field => 'El archivo PDF no es válido o contiene elementos activos no permitidos.',
                ]);
            }

            $pdfStructure = self::extractPdfStructureWithoutBinaryStreams($raw);
            if (
                preg_match('/\/(?:JS|JavaScript|Launch|SubmitForm|ImportData|RichMedia)\b/', $pdfStructure) === 1
                || preg_match('/<\s*script\b/i', $pdfStructure) === 1
            ) {
                throw ValidationException::withMessages([
                    $field => 'El archivo PDF no es válido o contiene elementos activos no permitidos.',
                ]);
            }

            return;
        }

        if (preg_match('/<\?(?:php|=)/i', $raw) === 1 || preg_match('/phar:\/\//i', $raw) === 1) {
            throw ValidationException::withMessages([
                $field => 'El archivo contiene contenido no permitido.',
            ]);
        }

        if ($ext === 'doc') {
            if (! str_starts_with($raw, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
                throw ValidationException::withMessages([
                    $field => 'El archivo DOC no tiene una estructura válida.',
                ]);
            }

            return;
        }

        if ($ext === 'docx') {
            if (! str_starts_with($raw, "PK\x03\x04") || ! class_exists(ZipArchive::class)) {
                throw ValidationException::withMessages([
                    $field => 'El archivo DOCX no es válido.',
                ]);
            }

            $zip = new ZipArchive;
            if ($zip->open($realPath, ZipArchive::RDONLY) !== true) {
                throw ValidationException::withMessages([
                    $field => 'El archivo DOCX está dañado.',
                ]);
            }

            $valid = $zip->locateName('[Content_Types].xml') !== false;
            if ($valid) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (
                        str_contains($name, '..')
                        || str_contains($name, "\0")
                        || preg_match('/\.(?:php[0-9]?|phtml|phar|cgi|pl|py|sh)$/i', $name) === 1
                    ) {
                        $valid = false;
                        break;
                    }
                }
            }
            $zip->close();

            if (! $valid) {
                throw ValidationException::withMessages([
                    $field => 'El archivo DOCX no es válido o contiene elementos no permitidos.',
                ]);
            }
        }
    }

    private static function extractPdfStructureWithoutBinaryStreams(string $raw): string
    {
        $len = strlen($raw);
        $offset = 0;
        $chunks = [];

        while ($offset < $len) {
            $pos = strpos($raw, 'stream', $offset);
            if ($pos === false) {
                $chunks[] = substr($raw, $offset);
                break;
            }

            $prevChar = $pos > 0 ? $raw[$pos - 1] : '';
            $afterPos = $pos + 6;
            $isLineBreak = ($afterPos < $len && $raw[$afterPos] === "\n")
                || ($afterPos + 1 < $len && $raw[$afterPos] === "\r" && $raw[$afterPos + 1] === "\n");
            $isWordStart = $pos === 0 || ! ctype_alpha($prevChar);

            if (! $isWordStart || ! $isLineBreak) {
                $chunks[] = substr($raw, $offset, ($pos - $offset) + 6);
                $offset = $afterPos;

                continue;
            }

            $chunks[] = substr($raw, $offset, $pos - $offset);
            $endPos = strpos($raw, 'endstream', $afterPos);
            if ($endPos === false) {
                break;
            }
            $offset = $endPos + 9;
        }

        return implode(' ', $chunks);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function sanitizeImageBytes(UploadedFile $file, string $field): array
    {
        $realPath = $file->getRealPath();
        $raw = $realPath ? @file_get_contents($realPath) : false;

        if ($raw === false || $raw === '' || self::containsExecutablePayload($raw)) {
            throw ValidationException::withMessages([
                $field => 'La imagen contiene contenido no permitido o está dañada.',
            ]);
        }

        $info = @getimagesizefromstring($raw);
        if (
            ! is_array($info)
            || ! isset($info[0], $info[1], $info[2])
            || $info[0] < 1
            || $info[1] < 1
            || ($info[0] * $info[1]) > 64000000
            || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
        ) {
            throw ValidationException::withMessages([
                $field => 'El archivo no es una imagen válida (JPG, PNG, GIF o WebP).',
            ]);
        }

        if ($info[2] === IMAGETYPE_GIF && preg_match_all('/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $raw) > 1) {
            return [$raw, 'gif'];
        }

        $gd = @imagecreatefromstring($raw);
        if ($gd === false) {
            throw ValidationException::withMessages([
                $field => 'No se pudo procesar la imagen subida.',
            ]);
        }

        ob_start();
        $ext = 'png';
        $ok = false;

        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                $ok = imagejpeg($gd, null, 90);
                $ext = 'jpg';
                break;
            case IMAGETYPE_PNG:
                imagealphablending($gd, false);
                imagesavealpha($gd, true);
                $ok = imagepng($gd, null, 6);
                $ext = 'png';
                break;
            case IMAGETYPE_WEBP:
                imagealphablending($gd, false);
                imagesavealpha($gd, true);
                $ok = function_exists('imagewebp') ? imagewebp($gd, null, 88) : imagepng($gd, null, 6);
                $ext = function_exists('imagewebp') ? 'webp' : 'png';
                break;
            case IMAGETYPE_GIF:
                $ok = imagegif($gd);
                $ext = 'gif';
                break;
        }

        $cleanBytes = ob_get_clean();
        imagedestroy($gd);

        if (! $ok || ! is_string($cleanBytes) || $cleanBytes === '') {
            throw ValidationException::withMessages([
                $field => 'Error al re-codificar la imagen subida.',
            ]);
        }

        return [$cleanBytes, $ext];
    }
}
