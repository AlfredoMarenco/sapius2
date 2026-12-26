<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserPlatformLicense;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Servicio central de licencias multiplataforma y control de dispositivos/MAC por alumno.
 * Gestiona `user_platform_licenses`, `user_devices` y sincronización hacia la columna legacy `users.mac_address`.
 * Incluye cupos extra, reemplazos, aprobación admin, QR de vinculación y fallback legacy.
 */
class DeviceLicenseService
{
    public const PLATFORM_WINDOWS = 'windows';

    public const PLATFORM_ANDROID = 'android';

    public const PLATFORM_IOS = 'ios';

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        return app(PublicSiteSettingsService::class)->getGroup('apps_licenses');
    }

    public function hasTables(): bool
    {
        return Schema::hasTable('user_platform_licenses') && Schema::hasTable('user_devices');
    }

    public function isMobileDeviceId(string $deviceId): bool
    {
        return (bool) preg_match('/^mob-(and|ios)-[a-z0-9_-]{8,56}$/', $deviceId);
    }

    public function detectPlatform(string $identifier, ?string $explicit = null): string
    {
        $normalized = strtolower(trim($identifier));
        if (str_starts_with($normalized, 'mob-and-')) {
            return self::PLATFORM_ANDROID;
        }
        if (str_starts_with($normalized, 'mob-ios-')) {
            return self::PLATFORM_IOS;
        }
        $exp = strtolower(trim((string) $explicit));
        if (in_array($exp, [self::PLATFORM_WINDOWS, self::PLATFORM_ANDROID, self::PLATFORM_IOS], true)) {
            return $exp;
        }

        return self::PLATFORM_WINDOWS;
    }

    public function hasApprovedEnrollment(User $user): bool
    {
        if (! Schema::hasTable('inscripciones')) {
            return false;
        }

        return Enrollment::where('user_id', $user->id)
            ->where('aceptado', 'si')
            ->exists();
    }

    public function isDemoUnlimited(User $user): bool
    {
        if (! $this->hasTables()) {
            return false;
        }

        return UserPlatformLicense::where('user_id', $user->id)
            ->where('is_demo_unlimited', true)
            ->exists();
    }

    // === Sincronización y Licencias Base ===

    public function ensureBaseLicensesForUser(User $user): void
    {
        if (! $this->hasTables()) {
            return;
        }

        $settings = $this->getSettings();
        $baseSlots = max(1, (int) ($settings['base_slots_per_platform'] ?? 1));
        $maxSlots = max($baseSlots, (int) ($settings['max_slots_per_platform'] ?? 2));

        foreach ([self::PLATFORM_WINDOWS, self::PLATFORM_ANDROID] as $platform) {
            UserPlatformLicense::firstOrCreate(
                ['user_id' => $user->id, 'platform' => $platform],
                [
                    'base_slots' => $baseSlots,
                    'extra_slots' => 0,
                    'max_slots' => $maxSlots,
                    'is_demo_unlimited' => false,
                ]
            );
        }
    }

    public function syncLegacyMacs(User $user): void
    {
        if (! $this->hasTables()) {
            return;
        }

        $rawMacs = '';
        if (Schema::hasColumn('users', 'mac_address')) {
            $rawMacs = (string) ($user->mac_address ?? '');
        } else {
            $rawMacs = (string) (Cache::get('user_mac_address:'.$user->id) ?? '');
            if ($rawMacs === '') {
                $rawMacs = (string) ($this->readElectronSession('macs', (string) $user->id) ?? '');
            }
        }

        $macs = array_values(array_unique(array_filter(array_map(
            fn (string $m) => strtolower(trim($m)),
            explode(',', $rawMacs)
        ))));

        if (empty($macs)) {
            return;
        }

        $this->ensureBaseLicensesForUser($user);
        $settings = $this->getSettings();
        $baseSlots = max(1, (int) ($settings['base_slots_per_platform'] ?? 1));
        $maxSlots = max($baseSlots, (int) ($settings['max_slots_per_platform'] ?? 2));

        foreach ($macs as $mac) {
            if (str_starts_with($mac, 'mob-') && ! $this->isMobileDeviceId($mac)) {
                continue;
            }

            $platform = $this->detectPlatform($mac);
            $licenseKey = $this->licenseKeyForPlatform($platform);
            UserPlatformLicense::firstOrCreate(
                ['user_id' => $user->id, 'platform' => $licenseKey],
                [
                    'base_slots' => $baseSlots,
                    'extra_slots' => 0,
                    'max_slots' => $maxSlots,
                    'is_demo_unlimited' => false,
                ]
            );

            $existing = UserDevice::where('user_id', $user->id)
                ->where('device_identifier', $mac)
                ->first();

            if (! $existing) {
                UserDevice::create([
                    'user_id' => $user->id,
                    'platform' => $platform,
                    'device_identifier' => $mac,
                    'device_name' => $this->defaultDeviceName($platform),
                    'status' => UserDevice::STATUS_ACTIVE,
                    'last_active_at' => now(),
                ]);
            }
        }
    }

    public function syncUserMacColumn(User $user): void
    {
        if (! $this->hasTables()) {
            return;
        }

        $activeIdentifiers = UserDevice::where('user_id', $user->id)
            ->where('status', UserDevice::STATUS_ACTIVE)
            ->orderBy('id')
            ->pluck('device_identifier')
            ->map(fn (string $id) => strtolower(trim($id)))
            ->filter()
            ->values()
            ->all();

        $joined = ! empty($activeIdentifiers) ? implode(', ', $activeIdentifiers) : null;

        if (Schema::hasColumn('users', 'mac_address')) {
            $user->mac_address = $joined;
            $user->save();
        } else {
            if ($joined !== null) {
                Cache::forever('user_mac_address:'.$user->id, $joined);
                $this->persistElectronSession('macs', (string) $user->id, $joined);
            } else {
                Cache::forget('user_mac_address:'.$user->id);
                $this->persistElectronSession('macs', (string) $user->id, '');
            }
        }
    }

    // === Validación y Vinculación de Dispositivos ===

    /**
     * @param  array{platform?: string|null, device_name?: string|null, app_version?: string|null, ip?: string|null}  $meta
     * @return array{http_status: int, payload: array<string, mixed>}
     */
    public function validateAndBindDevice(User $user, string $deviceIdentifier, array $meta = []): array
    {
        if ((bool) $user->is_blocked || ($user->strikes ?? 0) >= 100) {
            return [
                'http_status' => 403,
                'payload' => [
                    'success' => false,
                    'message' => 'Tu cuenta ha sido bloqueada temporalmente por políticas de seguridad.',
                    'is_blocked' => true,
                ],
            ];
        }

        if (! $user->hasRole('alumno')) {
            return [
                'http_status' => 200,
                'payload' => [
                    'success' => true,
                    'message' => 'Acceso libre para administradores/soporte.',
                ],
            ];
        }

        $normalized = strtolower(trim($deviceIdentifier));
        if ($normalized === '' || (str_starts_with($normalized, 'mob-') && ! $this->isMobileDeviceId($normalized))) {
            return [
                'http_status' => 422,
                'payload' => [
                    'success' => false,
                    'message' => str_starts_with($normalized, 'mob-')
                        ? 'Identificador de dispositivo móvil inválido.'
                        : 'Dirección MAC inválida.',
                    'is_blocked' => false,
                ],
            ];
        }

        if (! $this->hasTables()) {
            return $this->legacyValidateAndBindDevice($user, $normalized);
        }

        $this->syncLegacyMacs($user);

        $platform = $this->detectPlatform($normalized, $meta['platform'] ?? null);
        $deviceName = $this->sanitizeDeviceName($meta['device_name'] ?? null, $platform);
        $appVersion = isset($meta['app_version']) ? mb_substr(trim((string) $meta['app_version']), 0, 40) : null;
        $ip = isset($meta['ip']) ? mb_substr(trim((string) $meta['ip']), 0, 45) : null;

        if ($this->isDemoUnlimited($user)) {
            UserDevice::updateOrCreate(
                ['user_id' => $user->id, 'device_identifier' => $normalized],
                [
                    'platform' => $platform,
                    'device_name' => $deviceName,
                    'app_version' => $appVersion ?: null,
                    'status' => UserDevice::STATUS_ACTIVE,
                    'last_active_at' => now(),
                    'last_ip' => $ip ?: null,
                    'revoked_at' => null,
                    'revoked_reason' => null,
                ]
            );
            $this->syncUserMacColumn($user);

            return [
                'http_status' => 200,
                'payload' => [
                    'success' => true,
                    'message' => 'Dispositivo validado.',
                    'demo_bypass' => true,
                    'platform' => $platform,
                ],
            ];
        }

        $settings = $this->getSettings();
        $requireEnrollment = (bool) ($settings['require_approved_enrollment'] ?? true);

        if ($requireEnrollment && ! $this->hasApprovedEnrollment($user)) {
            return [
                'http_status' => 403,
                'payload' => [
                    'success' => false,
                    'license_required' => true,
                    'pending_request' => false,
                    'is_blocked' => false,
                    'platform' => $platform,
                    'message' => 'Necesitas contar con al menos un curso aprobado para activar tu licencia en esta aplicación.',
                ],
            ];
        }

        $this->ensureBaseLicensesForUser($user);

        $baseSlots = max(1, (int) ($settings['base_slots_per_platform'] ?? 1));
        $maxSlots = max($baseSlots, (int) ($settings['max_slots_per_platform'] ?? 2));
        $licenseKey = $this->licenseKeyForPlatform($platform);
        $bucketPlatforms = $this->bucketPlatformsForKey($licenseKey);

        $license = UserPlatformLicense::firstOrCreate(
            ['user_id' => $user->id, 'platform' => $licenseKey],
            [
                'base_slots' => $baseSlots,
                'extra_slots' => 0,
                'max_slots' => $maxSlots,
                'is_demo_unlimited' => false,
            ]
        );

        $existingDevice = UserDevice::where('user_id', $user->id)
            ->where('device_identifier', $normalized)
            ->first();

        $allowed = $license->allowedSlots();

        if ($existingDevice && $existingDevice->status === UserDevice::STATUS_ACTIVE) {
            $existingDevice->forceFill([
                'platform' => $platform,
                'device_name' => $meta['device_name'] ? $deviceName : ($existingDevice->device_name ?: $deviceName),
                'app_version' => $appVersion ?: $existingDevice->app_version,
                'last_active_at' => now(),
                'last_ip' => $ip ?: $existingDevice->last_ip,
            ])->save();

            $activeCount = UserDevice::where('user_id', $user->id)
                ->whereIn('platform', $bucketPlatforms)
                ->where('status', UserDevice::STATUS_ACTIVE)
                ->count();

            return [
                'http_status' => 200,
                'payload' => [
                    'success' => true,
                    'message' => 'Dispositivo validado.',
                    'platform' => $platform,
                    'license' => [
                        'used_slots' => $activeCount,
                        'allowed_slots' => $allowed,
                        'max_slots' => (int) $license->max_slots,
                    ],
                ],
            ];
        }

        $activeCount = UserDevice::where('user_id', $user->id)
            ->whereIn('platform', $bucketPlatforms)
            ->where('status', UserDevice::STATUS_ACTIVE)
            ->count();

        if ($activeCount < $allowed) {
            if ($existingDevice) {
                $existingDevice->forceFill([
                    'platform' => $platform,
                    'device_name' => $deviceName,
                    'app_version' => $appVersion ?: $existingDevice->app_version,
                    'status' => UserDevice::STATUS_ACTIVE,
                    'last_active_at' => now(),
                    'last_ip' => $ip ?: $existingDevice->last_ip,
                    'revoked_at' => null,
                    'revoked_reason' => null,
                ])->save();
            } else {
                UserDevice::create([
                    'user_id' => $user->id,
                    'platform' => $platform,
                    'device_identifier' => $normalized,
                    'device_name' => $deviceName,
                    'app_version' => $appVersion ?: null,
                    'status' => UserDevice::STATUS_ACTIVE,
                    'last_active_at' => now(),
                    'last_ip' => $ip ?: null,
                ]);
            }

            $this->syncUserMacColumn($user);

            $isMobile = in_array($platform, [self::PLATFORM_ANDROID, self::PLATFORM_IOS], true);

            return [
                'http_status' => 200,
                'payload' => [
                    'success' => true,
                    'message' => $isMobile
                        ? 'Dispositivo móvil vinculado con éxito.'
                        : 'Dirección MAC vinculada con éxito.',
                    'platform' => $platform,
                    'license' => [
                        'used_slots' => $activeCount + 1,
                        'allowed_slots' => $allowed,
                        'max_slots' => (int) $license->max_slots,
                    ],
                ],
            ];
        }

        return [
            'http_status' => 403,
            'payload' => [
                'success' => false,
                'limit_reached' => true,
                'pending_request' => true,
                'is_blocked' => false,
                'platform' => $platform,
                'used_slots' => $activeCount,
                'allowed_slots' => $allowed,
                'max_slots' => (int) $license->max_slots,
                'message' => "Alcanzaste el límite de dispositivos autorizados para esta plataforma ({$activeCount}/{$allowed}). Administra tus dispositivos desde tu panel web o solicita autorización a soporte.",
            ],
        ];
    }

    public function isDeviceAuthorized(User $user, string $deviceIdentifier): bool
    {
        if (! $user->hasRole('alumno')) {
            return true;
        }

        $normalized = strtolower(trim($deviceIdentifier));
        if ($normalized === '') {
            return false;
        }

        if (! $this->hasTables()) {
            return $this->legacyIsDeviceAuthorized($user, $normalized);
        }

        $this->syncLegacyMacs($user);

        if ($this->isDemoUnlimited($user)) {
            return true;
        }

        $device = UserDevice::where('user_id', $user->id)
            ->where('device_identifier', $normalized)
            ->where('status', UserDevice::STATUS_ACTIVE)
            ->first();

        if (! $device) {
            return false;
        }

        if (! $device->last_active_at || $device->last_active_at->lt(now()->subMinutes(5))) {
            $device->forceFill(['last_active_at' => now()])->save();
        }

        return true;
    }

    public function registerPendingDevice(User $user, string $deviceIdentifier, ?string $explicitPlatform = null, ?string $deviceName = null): void
    {
        $normalized = strtolower(trim($deviceIdentifier));
        if ($normalized === '') {
            return;
        }

        if ($user->hasRole('alumno') && Schema::hasColumn('users', 'pending_mac_address')) {
            $user->pending_mac_address = $normalized;
            $user->save();
        }

        if (! $this->hasTables() || ! $user->hasRole('alumno')) {
            return;
        }

        $platform = $this->detectPlatform($normalized, $explicitPlatform);
        $existing = UserDevice::where('user_id', $user->id)
            ->where('device_identifier', $normalized)
            ->first();

        if ($existing && $existing->status === UserDevice::STATUS_ACTIVE) {
            return;
        }

        UserDevice::updateOrCreate(
            ['user_id' => $user->id, 'device_identifier' => $normalized],
            [
                'platform' => $platform,
                'device_name' => $this->sanitizeDeviceName($deviceName, $platform),
                'status' => UserDevice::STATUS_PENDING,
                'revoked_at' => null,
                'revoked_reason' => null,
            ]
        );
    }

    /**
     * @return array{success: bool, message: string, next_available_at?: string|null}
     */
    public function replaceDevice(User $user, int $deviceId): array
    {
        if (! $this->hasTables()) {
            return ['success' => false, 'message' => 'El sistema de licencias aún no está disponible.'];
        }

        $this->syncLegacyMacs($user);

        return DB::transaction(function () use ($user, $deviceId): array {
            $device = UserDevice::where('user_id', $user->id)
                ->where('id', $deviceId)
                ->where('status', UserDevice::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            if (! $device) {
                return ['success' => false, 'message' => 'Dispositivo no encontrado o ya fue revocado.'];
            }

            $settings = $this->getSettings();
            $cooldownDays = max(0, (int) ($settings['self_replace_cooldown_days'] ?? 30));

            $licenseKey = $this->licenseKeyForPlatform($device->platform);
            $license = UserPlatformLicense::firstOrCreate(
                ['user_id' => $user->id, 'platform' => $licenseKey],
                [
                    'base_slots' => max(1, (int) ($settings['base_slots_per_platform'] ?? 1)),
                    'extra_slots' => 0,
                    'max_slots' => max(1, (int) ($settings['max_slots_per_platform'] ?? 2)),
                    'is_demo_unlimited' => false,
                ]
            );

            if ($cooldownDays > 0 && $license->last_self_replace_at && ! $license->is_demo_unlimited) {
                $nextAvailable = $license->last_self_replace_at->copy()->addDays($cooldownDays);
                if (now()->lt($nextAvailable)) {
                    return [
                        'success' => false,
                        'message' => 'Ya realizaste un cambio de equipo recientemente. Podrás reemplazar otro dispositivo el '.$nextAvailable->format('d/m/Y').'.',
                        'next_available_at' => $nextAvailable->toIso8601String(),
                    ];
                }
            }

            $device->forceFill([
                'status' => UserDevice::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_reason' => 'student_self_replace',
            ])->save();

            $license->forceFill([
                'last_self_replace_at' => now(),
            ])->save();

            $this->syncUserMacColumn($user);
            $this->revokeActiveApiToken($user);

            return [
                'success' => true,
                'message' => 'Dispositivo desvinculado correctamente. Ya puedes iniciar sesión en tu nuevo equipo.',
            ];
        });
    }

    // === Administración de Cupos y Dispositivos ===

    public function grantExtraSlot(User $user, string $target, int $slots = 1): void
    {
        if (! $this->hasTables()) {
            return;
        }

        $settings = $this->getSettings();
        $baseSlots = max(1, (int) ($settings['base_slots_per_platform'] ?? 1));
        $maxSlots = max($baseSlots, (int) ($settings['max_slots_per_platform'] ?? 2));
        $slots = max(1, $slots);

        $platforms = $target === 'bundle'
            ? [self::PLATFORM_WINDOWS, self::PLATFORM_ANDROID]
            : [$target];

        DB::transaction(function () use ($user, $platforms, $slots, $baseSlots, $maxSlots): void {
            $this->ensureBaseLicensesForUser($user);

            foreach ($platforms as $platform) {
                $license = UserPlatformLicense::where('user_id', $user->id)
                    ->where('platform', $platform)
                    ->lockForUpdate()
                    ->first();

                if (! $license) {
                    $license = UserPlatformLicense::create([
                        'user_id' => $user->id,
                        'platform' => $platform,
                        'base_slots' => $baseSlots,
                        'extra_slots' => 0,
                        'max_slots' => $maxSlots,
                        'is_demo_unlimited' => false,
                    ]);
                }

                $effectiveMax = max((int) $license->max_slots, $maxSlots);
                $maxExtraAllowed = max(0, $effectiveMax - (int) $license->base_slots);
                $nextExtra = min($maxExtraAllowed, (int) $license->extra_slots + $slots);

                $license->forceFill([
                    'max_slots' => $effectiveMax,
                    'extra_slots' => $nextExtra,
                ])->save();
            }
        });
    }

    public function revokeDeviceByAdmin(User $user, int $deviceId, ?string $reason = 'admin_revoked'): bool
    {
        if (! $this->hasTables()) {
            return false;
        }

        $device = UserDevice::where('user_id', $user->id)->where('id', $deviceId)->first();
        if (! $device) {
            return false;
        }

        $device->forceFill([
            'status' => UserDevice::STATUS_REVOKED,
            'revoked_at' => now(),
            'revoked_reason' => $reason ?: 'admin_revoked',
        ])->save();

        $this->syncUserMacColumn($user);

        return true;
    }

    public function clearAllDevicesByAdmin(User $user): void
    {
        if ($this->hasTables()) {
            UserDevice::where('user_id', $user->id)
                ->where('status', UserDevice::STATUS_ACTIVE)
                ->update([
                    'status' => UserDevice::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'revoked_reason' => 'admin_clear_all',
                ]);
            $this->syncUserMacColumn($user);
        } elseif (Schema::hasColumn('users', 'mac_address')) {
            $user->mac_address = null;
            $user->save();
        }
    }

    public function approvePendingDeviceByAdmin(User $user): bool
    {
        $pending = strtolower(trim((string) ($user->pending_mac_address ?? '')));
        if ($pending === '' && $this->hasTables()) {
            $pendingRow = UserDevice::where('user_id', $user->id)
                ->where('status', UserDevice::STATUS_PENDING)
                ->latest('updated_at')
                ->first();
            if ($pendingRow) {
                $pending = strtolower(trim($pendingRow->device_identifier));
            }
        }

        if ($pending === '') {
            return false;
        }

        if ($this->hasTables()) {
            $this->syncLegacyMacs($user);
            $this->ensureBaseLicensesForUser($user);
            $platform = $this->detectPlatform($pending);

            $device = UserDevice::updateOrCreate(
                ['user_id' => $user->id, 'device_identifier' => $pending],
                [
                    'platform' => $platform,
                    'device_name' => $this->defaultDeviceName($platform),
                    'status' => UserDevice::STATUS_ACTIVE,
                    'last_active_at' => now(),
                    'revoked_at' => null,
                    'revoked_reason' => null,
                ]
            );

            $licenseKey = $this->licenseKeyForPlatform($platform);
            $bucketPlatforms = $this->bucketPlatformsForKey($licenseKey);
            // Ensure license allows approved devices so admin approvals remain valid
            $activeCount = UserDevice::where('user_id', $user->id)
                ->whereIn('platform', $bucketPlatforms)
                ->where('status', UserDevice::STATUS_ACTIVE)
                ->count();
            $license = UserPlatformLicense::firstOrCreate(
                ['user_id' => $user->id, 'platform' => $licenseKey],
                ['base_slots' => 1, 'extra_slots' => 0, 'max_slots' => 2, 'is_demo_unlimited' => false]
            );
            if ($activeCount > $license->allowedSlots()) {
                $license->extra_slots = max((int) $license->extra_slots, $activeCount - (int) $license->base_slots);
                $license->max_slots = max((int) $license->max_slots, $activeCount);
                $license->save();
            }

            if (Schema::hasColumn('users', 'pending_mac_address')) {
                $user->pending_mac_address = null;
            }
            $this->syncUserMacColumn($user);

            return (bool) $device;
        }

        if (! Schema::hasColumn('users', 'mac_address') || ! Schema::hasColumn('users', 'pending_mac_address')) {
            return false;
        }

        if ($user->mac_address) {
            $user->mac_address = $user->mac_address.', '.$pending;
        } else {
            $user->mac_address = $pending;
        }
        $user->pending_mac_address = null;
        $user->save();

        return true;
    }

    public function rejectPendingDeviceByAdmin(User $user): void
    {
        $pending = strtolower(trim((string) ($user->pending_mac_address ?? '')));
        if (Schema::hasColumn('users', 'pending_mac_address')) {
            $user->pending_mac_address = null;
            $user->save();
        }

        if ($this->hasTables()) {
            $query = UserDevice::where('user_id', $user->id)
                ->where('status', UserDevice::STATUS_PENDING);
            if ($pending !== '') {
                $query->where('device_identifier', $pending);
            }
            $query->update([
                'status' => UserDevice::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_reason' => 'admin_rejected',
            ]);
        }
    }

    public function setDemoUnlimited(User $user, bool $enabled): void
    {
        if (! $this->hasTables()) {
            return;
        }

        $this->ensureBaseLicensesForUser($user);
        UserPlatformLicense::where('user_id', $user->id)
            ->update(['is_demo_unlimited' => $enabled]);
    }

    // === Resumen, QR y Helpers de Plataforma ===

    public function generateQrSvg(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        try {
            $renderer = new ImageRenderer(
                new RendererStyle(160, 1),
                new SvgImageBackEnd
            );
            $writer = new Writer($renderer);

            return $writer->writeString($trimmed);
        } catch (Throwable) {
            return null;
        }
    }

    public function maskIdentifier(string $identifier): string
    {
        $clean = trim($identifier);
        $len = strlen($clean);
        if ($len <= 8) {
            return $clean;
        }

        return substr($clean, 0, 8).'••••'.substr($clean, -4);
    }

    /**
     * @return array<string, mixed>
     */
    public function getStudentSummary(User $user): array
    {
        $settings = $this->getSettings();
        $hasTables = $this->hasTables();
        $hasApprovedEnrollment = $this->hasApprovedEnrollment($user);
        $baseSlots = max(1, (int) ($settings['base_slots_per_platform'] ?? 1));
        $maxSlots = max($baseSlots, (int) ($settings['max_slots_per_platform'] ?? 2));
        $cooldownDays = max(0, (int) ($settings['self_replace_cooldown_days'] ?? 30));

        if ($hasTables) {
            $this->syncLegacyMacs($user);
            if ($hasApprovedEnrollment) {
                $this->ensureBaseLicensesForUser($user);
            }
        }

        $licenses = $hasTables
            ? UserPlatformLicense::where('user_id', $user->id)->get()->keyBy('platform')
            : collect();

        $devices = $hasTables
            ? UserDevice::where('user_id', $user->id)
                ->where('status', UserDevice::STATUS_ACTIVE)
                ->orderByDesc('last_active_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $isDemo = $licenses->contains(fn (UserPlatformLicense $l) => (bool) $l->is_demo_unlimited);
        $hasLicense = $isDemo || $hasApprovedEnrollment || ! ((bool) ($settings['require_approved_enrollment'] ?? true));

        $buildPlatform = function (string $platform) use ($licenses, $devices, $baseSlots, $maxSlots, $cooldownDays, $hasLicense): array {
            /** @var UserPlatformLicense|null $lic */
            $lic = $licenses->get($platform);
            $effectiveBase = $lic ? (int) $lic->base_slots : $baseSlots;
            $effectiveExtra = $lic ? (int) $lic->extra_slots : 0;
            $effectiveMax = $lic ? max((int) $lic->max_slots, $maxSlots) : $maxSlots;
            $allowed = $hasLicense ? min($effectiveMax, $effectiveBase + $effectiveExtra) : 0;

            $platformDevices = $devices
                ->whereIn('platform', $this->bucketPlatformsForKey($platform))
                ->values()
                ->map(fn (UserDevice $d) => [
                    'id' => $d->id,
                    'platform' => $d->platform,
                    'device_name' => $d->device_name ?: $this->defaultDeviceName($d->platform),
                    'masked_identifier' => $this->maskIdentifier($d->device_identifier),
                    'app_version' => $d->app_version,
                    'last_active_at' => $d->last_active_at?->toIso8601String(),
                    'last_active_label' => $d->last_active_at?->format('d/m/Y H:i'),
                ])
                ->all();

            $nextReplaceAt = null;
            $canReplaceNow = true;
            if ($cooldownDays > 0 && $lic && $lic->last_self_replace_at && ! $lic->is_demo_unlimited) {
                $candidate = $lic->last_self_replace_at->copy()->addDays($cooldownDays);
                if (now()->lt($candidate)) {
                    $canReplaceNow = false;
                    $nextReplaceAt = $candidate->format('d/m/Y');
                }
            }

            return [
                'platform' => $platform,
                'used_slots' => count($platformDevices),
                'allowed_slots' => $allowed,
                'base_slots' => $effectiveBase,
                'extra_slots' => $effectiveExtra,
                'max_slots' => $effectiveMax,
                'can_buy_extra' => $hasLicense && $allowed < $effectiveMax,
                'can_replace_now' => $canReplaceNow,
                'next_replace_date' => $nextReplaceAt,
                'devices' => $platformDevices,
            ];
        };

        $windowsSummary = $buildPlatform(self::PLATFORM_WINDOWS);
        $androidSummary = $buildPlatform(self::PLATFORM_ANDROID);

        $windowsStoreUrl = trim((string) ($settings['windows_store_url'] ?? ''));
        $windowsDirectUrl = trim((string) ($settings['windows_direct_download_url'] ?? ''));
        $windowsStoreReady = (bool) ($settings['windows_store_ready'] ?? false) && $windowsStoreUrl !== '';

        $androidStoreUrl = trim((string) ($settings['android_play_store_url'] ?? 'https://play.google.com/store/apps/details?id=mx.com.sapius.mobile'));
        $androidStoreReady = (bool) ($settings['android_store_ready'] ?? false) && $androidStoreUrl !== '';

        $addons = [];
        if ($hasLicense) {
            $windowsPrice = $this->getAddonPrice('windows');
            if ($windowsSummary['can_buy_extra'] && $windowsPrice !== null) {
                $addons[] = [
                    'target' => 'windows',
                    'label' => '+1 Equipo Windows',
                    'description' => 'Autoriza una segunda computadora Windows (1 sesión activa a la vez).',
                    'price' => $windowsPrice,
                    'currency' => 'MXN',
                ];
            }
            $androidPrice = $this->getAddonPrice('android');
            if ($androidSummary['can_buy_extra'] && $androidPrice !== null) {
                $addons[] = [
                    'target' => 'android',
                    'label' => '+1 Dispositivo Android',
                    'description' => 'Autoriza un segundo celular o tablet Android (1 sesión activa a la vez).',
                    'price' => $androidPrice,
                    'currency' => 'MXN',
                ];
            }
            $bundlePrice = $this->getAddonPrice('bundle');
            if ($windowsSummary['can_buy_extra'] && $androidSummary['can_buy_extra'] && $bundlePrice !== null) {
                $addons[] = [
                    'target' => 'bundle',
                    'label' => 'Pack Multi-Dispositivo (+1 Windows +1 Android)',
                    'description' => 'Hasta 2 PCs Windows y 2 dispositivos Android autorizados con descuento.',
                    'price' => $bundlePrice,
                    'currency' => 'MXN',
                ];
            }
        }

        return [
            'has_license' => $hasLicense,
            'has_approved_enrollment' => $hasApprovedEnrollment,
            'is_demo_unlimited' => $isDemo,
            'show_dashboard_promo' => (bool) ($settings['show_dashboard_promo'] ?? true),
            'all_platforms_linked' => $windowsSummary['used_slots'] > 0 && $androidSummary['used_slots'] > 0,
            'has_unpriced_extra_capacity' => $hasLicense
                && ($windowsSummary['can_buy_extra'] || $androidSummary['can_buy_extra'])
                && empty($addons),
            'self_replace_cooldown_days' => $cooldownDays,
            'downloads' => [
                'windows' => [
                    'version' => (string) ($settings['windows_version'] ?? '2.3.12'),
                    'store_ready' => $windowsStoreReady,
                    'store_url' => $windowsStoreUrl,
                    'direct_url' => $windowsDirectUrl,
                    'primary_url' => $windowsStoreReady ? $windowsStoreUrl : $windowsDirectUrl,
                ],
                'android' => [
                    'version' => (string) ($settings['android_version'] ?? '1.0.0'),
                    'store_ready' => $androidStoreReady,
                    'store_url' => $androidStoreUrl,
                    'qr_svg' => $this->generateQrSvg($androidStoreUrl),
                ],
            ],
            'platforms' => [
                'windows' => $windowsSummary,
                'android' => $androidSummary,
            ],
            'addons' => $addons,
        ];
    }

    public function getAddonPrice(string $target): ?float
    {
        $settings = $this->getSettings();

        $raw = match ($target) {
            'windows' => $settings['extra_windows_slot_price'] ?? null,
            'android' => $settings['extra_android_slot_price'] ?? null,
            'bundle' => $settings['extra_bundle_price'] ?? null,
            default => null,
        };

        if (! is_numeric($raw)) {
            return null;
        }

        $price = (float) $raw;

        return $price > 0 ? $price : null;
    }

    // === Helpers Internos y Fallback Legacy ===

    private function revokeActiveApiToken(User $user): void
    {
        if (Schema::hasColumn('users', 'api_token')) {
            $user->api_token = null;
            $user->save();

            return;
        }

        $file = storage_path('app/electron-auth/sessions.json');
        if (! is_file($file)) {
            return;
        }
        $decoded = json_decode((string) @file_get_contents($file), true);
        if (! is_array($decoded) || ! is_array($decoded['tokens'] ?? null)) {
            return;
        }
        $changed = false;
        foreach ($decoded['tokens'] as $tok => $uid) {
            if ((int) $uid === (int) $user->id) {
                Cache::forget('electron_api_token:'.$tok);
                unset($decoded['tokens'][$tok]);
                $changed = true;
            }
        }
        if ($changed) {
            @file_put_contents($file, json_encode($decoded, JSON_PRETTY_PRINT), LOCK_EX);
        }
    }

    private function licenseKeyForPlatform(string $platform): string
    {
        return $platform === self::PLATFORM_IOS ? self::PLATFORM_ANDROID : $platform;
    }

    /**
     * @return array<int, string>
     */
    private function bucketPlatformsForKey(string $licenseKey): array
    {
        if ($licenseKey === self::PLATFORM_ANDROID) {
            return [self::PLATFORM_ANDROID, self::PLATFORM_IOS];
        }

        return [$licenseKey];
    }

    private function defaultDeviceName(string $platform): string
    {
        return match ($platform) {
            self::PLATFORM_ANDROID => 'Dispositivo Android',
            self::PLATFORM_IOS => 'Dispositivo iOS',
            default => 'Equipo Windows',
        };
    }

    private function sanitizeDeviceName(?string $raw, string $platform): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return $this->defaultDeviceName($platform);
        }

        return mb_substr($trimmed, 0, 120);
    }

    /**
     * Fallback validation when device licensing tables are not yet migrated.
     *
     * @return array{http_status: int, payload: array<string, mixed>}
     */
    private function legacyValidateAndBindDevice(User $user, string $normalizedMac): array
    {
        $hasMacColumn = Schema::hasColumn('users', 'mac_address');
        if ($hasMacColumn) {
            $macs = array_values(array_filter(array_map(fn ($mac) => strtolower(trim($mac)), explode(',', (string) $user->mac_address))));
        } else {
            $cachedMac = Cache::get('user_mac_address:'.$user->id);
            if (! $cachedMac) {
                $cachedMac = $this->readElectronSession('macs', (string) $user->id);
                if ($cachedMac) {
                    Cache::forever('user_mac_address:'.$user->id, $cachedMac);
                }
            }
            $macs = array_values(array_filter(array_map(fn ($mac) => strtolower(trim($mac)), explode(',', (string) $cachedMac))));
        }

        if (in_array($normalizedMac, $macs, true)) {
            return ['http_status' => 200, 'payload' => ['success' => true, 'message' => 'Dispositivo validado.']];
        }

        $incomingIsMobile = $this->isMobileDeviceId($normalizedMac);
        $hasMobileBound = collect($macs)->contains(fn (string $m) => $this->isMobileDeviceId($m));
        $hasDesktopBound = collect($macs)->contains(fn (string $m) => ! str_starts_with($m, 'mob-'));

        if (($incomingIsMobile && ! $hasMobileBound) || (! $incomingIsMobile && ! $hasDesktopBound)) {
            $macs[] = $normalizedMac;
            $joined = implode(', ', $macs);
            if ($hasMacColumn) {
                $user->mac_address = $joined;
                $user->save();
            } else {
                Cache::forever('user_mac_address:'.$user->id, $joined);
                $this->persistElectronSession('macs', (string) $user->id, $joined);
            }

            return [
                'http_status' => 200,
                'payload' => [
                    'success' => true,
                    'message' => $incomingIsMobile ? 'Dispositivo móvil vinculado con éxito.' : 'Dirección MAC vinculada con éxito.',
                ],
            ];
        }

        return [
            'http_status' => 403,
            'payload' => [
                'success' => false,
                'message' => 'Este dispositivo no está autorizado para esta cuenta. Por favor solicita autorización o contacta a soporte.',
                'pending_request' => true,
                'is_blocked' => false,
            ],
        ];
    }

    private function legacyIsDeviceAuthorized(User $user, string $mac): bool
    {
        if (Schema::hasColumn('users', 'mac_address')) {
            $macs = array_filter(array_map(fn ($m) => strtolower(trim($m)), explode(',', (string) $user->mac_address)));
        } else {
            $cachedMac = Cache::get('user_mac_address:'.$user->id);
            if (! $cachedMac) {
                $cachedMac = $this->readElectronSession('macs', (string) $user->id);
                if ($cachedMac) {
                    Cache::forever('user_mac_address:'.$user->id, $cachedMac);
                }
            }
            $macs = array_filter(array_map(fn ($m) => strtolower(trim($m)), explode(',', (string) $cachedMac)));
        }

        return in_array($mac, $macs, true);
    }

    private function persistElectronSession(string $bucket, string $key, mixed $value): void
    {
        $file = storage_path('app/electron-auth/sessions.json');
        $data = ['tokens' => [], 'macs' => []];
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $data['tokens'] = is_array($decoded['tokens'] ?? null) ? $decoded['tokens'] : [];
                $data['macs'] = is_array($decoded['macs'] ?? null) ? $decoded['macs'] : [];
            }
        }
        $data[$bucket][$key] = $value;
        @mkdir(dirname($file), 0775, true);
        @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function readElectronSession(string $bucket, string $key): mixed
    {
        $file = storage_path('app/electron-auth/sessions.json');
        if (! is_file($file)) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($file), true);

        return is_array($decoded) ? ($decoded[$bucket][$key] ?? null) : null;
    }
}
