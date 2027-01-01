<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Archivo de guía PDF asignado a un curso programado (tabla `file_guias`).
 * Almacena nombre hash en `url` y metadatos opcionales (`original_name`, `size_bytes`, `uploaded_by`).
 */
class FileGuia extends Model
{
    protected $fillable = [
        'url',
        'curso_programado_id',
        'original_name',
        'size_bytes',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'curso_programado_id' => 'integer',
            'size_bytes' => 'integer',
            'uploaded_by' => 'integer',
        ];
    }

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public static function hasMetadataColumns(): bool
    {
        static $cached = null;

        if ($cached === null) {
            $cached = Schema::hasTable('file_guias')
                && Schema::hasColumn('file_guias', 'original_name')
                && Schema::hasColumn('file_guias', 'size_bytes')
                && Schema::hasColumn('file_guias', 'uploaded_by');
        }

        return $cached;
    }

    /**
     * Resuelve de forma segura la ruta física del PDF dentro de las raíces permitidas.
     */
    public function resolveDiskPath(): ?string
    {
        return self::resolvePathForFilename((string) $this->url);
    }

    public static function resolvePathForFilename(string $rawUrl): ?string
    {
        $cleanUrl = ltrim(str_replace('\\', '/', $rawUrl), '/');
        if ($cleanUrl === '' || str_contains($cleanUrl, '..') || str_contains($cleanUrl, "\0")) {
            return null;
        }
        $basename = basename($cleanUrl);

        $roots = [
            storage_path('app/files/medias'),
            storage_path('app/public/files/medias'),
            storage_path('app/public'),
            storage_path('app/uploads'),
        ];

        $candidates = [
            storage_path('app/files/medias/'.$cleanUrl),
            storage_path('app/files/medias/'.$basename),
            storage_path('app/public/files/medias/'.$cleanUrl),
            storage_path('app/public/files/medias/'.$basename),
            storage_path('app/public/'.$cleanUrl),
            storage_path('app/uploads/'.$cleanUrl),
            storage_path('app/uploads/'.$basename),
        ];

        $prodBases = array_filter([
            '/home/wwsapi/SapiusProduction',
            '/home/wwsapi/public_html',
            '/home/wwsapi/Sapius',
        ], fn (string $dir) => is_dir($dir));

        foreach ($prodBases as $prodBase) {
            $roots[] = $prodBase.'/storage/app/files/medias';
            $roots[] = $prodBase.'/storage/app/public/files/medias';
            $roots[] = $prodBase.'/storage/app/public';
            $roots[] = $prodBase.'/storage/app/uploads';

            $candidates[] = $prodBase.'/storage/app/files/medias/'.$cleanUrl;
            $candidates[] = $prodBase.'/storage/app/files/medias/'.$basename;
            $candidates[] = $prodBase.'/storage/app/public/files/medias/'.$cleanUrl;
            $candidates[] = $prodBase.'/storage/app/public/files/medias/'.$basename;
            $candidates[] = $prodBase.'/storage/app/public/'.$cleanUrl;
            $candidates[] = $prodBase.'/storage/app/uploads/'.$cleanUrl;
            $candidates[] = $prodBase.'/storage/app/uploads/'.$basename;
        }

        $realRoots = [];
        foreach ($roots as $root) {
            $real = realpath($root);
            if ($real !== false) {
                $realRoots[] = rtrim($real, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
            }
        }

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real === false || ! is_file($real)) {
                continue;
            }
            foreach ($realRoots as $realRoot) {
                if (str_starts_with($real, $realRoot)) {
                    return $real;
                }
            }
        }

        return null;
    }

    /**
     * Elimina el archivo físico en `storage/app/files/medias` solo si ningún otro
     * registro de `file_guias` lo referencia (evita borrar archivos compartidos).
     */
    public static function deleteFileIfUnreferenced(?string $rawUrl, ?int $excludeRecordId = null): bool
    {
        $cleanUrl = ltrim(str_replace('\\', '/', (string) $rawUrl), '/');
        if ($cleanUrl === '' || str_contains($cleanUrl, '..') || str_contains($cleanUrl, "\0")) {
            return false;
        }

        $basename = basename($cleanUrl);
        $query = self::query()->where(function ($q) use ($cleanUrl, $basename) {
            $q->where('url', $cleanUrl)->orWhere('url', $basename);
        });

        if ($excludeRecordId !== null) {
            $query->where('id', '!=', $excludeRecordId);
        }

        if ($query->exists()) {
            return false;
        }

        $mediasRoot = realpath(storage_path('app/files/medias'));
        if ($mediasRoot === false) {
            return false;
        }
        $mediasRoot = rtrim($mediasRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        $target = realpath(storage_path('app/files/medias/'.$basename));
        if ($target === false || ! is_file($target) || ! str_starts_with($target, $mediasRoot)) {
            return false;
        }

        return @unlink($target);
    }

    /**
     * Serializa los metadatos seguros para los modales y listados del panel Admin.
     *
     * @return array{
     *     id: int,
     *     original_name: ?string,
     *     display_name: string,
     *     size_bytes: ?int,
     *     exists_on_disk: bool,
     *     updated_at: ?string,
     *     updated_at_label: ?string,
     *     uploaded_by_name: ?string,
     *     preview_url: string,
     *     delete_url: string
     * }
     */
    public function toAdminPayload(): array
    {
        $diskPath = $this->resolveDiskPath();
        $existsOnDisk = $diskPath !== null;
        $sizeBytes = $this->size_bytes;

        if (($sizeBytes === null || $sizeBytes <= 0) && $diskPath !== null) {
            $detectedSize = @filesize($diskPath);
            if ($detectedSize !== false) {
                $sizeBytes = (int) $detectedSize;
            }
        }

        $originalName = self::hasMetadataColumns() ? ($this->original_name ?: null) : null;
        $uploader = $this->relationLoaded('uploader') ? $this->getRelation('uploader') : null;
        $uploadedByName = $uploader
            ? (trim(($uploader->nombre ?? $uploader->first_name ?? '').' '.($uploader->apellido ?? $uploader->last_name ?? '')) ?: ($uploader->name ?? $uploader->email))
            : null;

        $timestamp = $this->updated_at ?? $this->created_at;

        return [
            'id' => (int) $this->id,
            'original_name' => $originalName,
            'display_name' => $originalName ?: 'Guía PDF cargada (archivo previo)',
            'size_bytes' => $sizeBytes !== null ? (int) $sizeBytes : null,
            'exists_on_disk' => $existsOnDisk,
            'updated_at' => $timestamp?->toIso8601String(),
            'updated_at_label' => $timestamp?->timezone(config('app.timezone', 'America/Mexico_City'))->format('d/m/Y H:i'),
            'uploaded_by_name' => $uploadedByName,
            'preview_url' => route('admin.schedules.guia.preview', ['schedule' => $this->curso_programado_id], false),
            'delete_url' => route('admin.schedules.guia.destroy', ['schedule' => $this->curso_programado_id], false),
        ];
    }
}
