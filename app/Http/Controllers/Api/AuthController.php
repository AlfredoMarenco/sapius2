<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserStrikeHistory;
use App\Services\DeviceLicenseService;
use App\Services\StrikeService;
use App\Support\StrikeDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Authenticate user from Electron app.
     *
     * @return JsonResponse
     */
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = User::where('username', $request->username)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Credenciales inválidas.',
            ], 401);
        }

        if ($user->activo !== 'si') {
            return response()->json([
                'message' => 'Tu cuenta se encuentra desactivada. Por favor contacta a soporte.',
            ], 403);
        }

        // Destroy existing web session if any to enforce single active session
        if (Schema::hasColumn('users', 'session_id')) {
            $previous_session = $user->session_id;
            if ($previous_session) {
                try {
                    Session::getHandler()->destroy($previous_session);
                } catch (\Throwable $e) {
                    // Ignore if session handler store is not persistent (e.g. array driver in tests)
                }
            }

            if (config('elearning.enforce_single_session', true)) {
                $user->session_id = '__api_session_'.Str::random(16);
            } else {
                $user->session_id = null;
            }
        }

        // Generate a new API token every time a new login occurs from Electron to invalidate previous Electron instances
        $generatedToken = Str::random(80);
        if (Schema::hasColumn('users', 'api_token')) {
            $user->api_token = $generatedToken;
            $user->save();
        } else {
            // Soporte fallback sin alterar la tabla users (Cache + archivo persistente resistente a optimize:clear)
            $this->revokeFallbackTokensForUser((int) $user->id);
            \Illuminate\Support\Facades\Cache::put('electron_api_token:'.$generatedToken, $user->id, now()->addDays(30));
            $this->persistElectronSession('tokens', $generatedToken, $user->id);
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'nombre' => $user->nombre,
                'email' => $user->email,
                'rol' => $user->rol, // Roles handled via User::getRolAttribute()
            ],
            'api_token' => $generatedToken,
        ]);
    }

    /**
     * Validate or link MAC address.
     *
     * @return JsonResponse
     */
    public function validateMac(Request $request, DeviceLicenseService $licenseService)
    {
        $request->validate([
            'mac_address' => 'required|string',
            'platform' => 'nullable|string|in:windows,android,ios',
            'device_name' => 'nullable|string|max:120',
            'app_version' => 'nullable|string|max:40',
        ]);

        $user = $request->user();
        $result = $licenseService->validateAndBindDevice($user, (string) $request->mac_address, [
            'platform' => $request->input('platform'),
            'device_name' => $request->input('device_name'),
            'app_version' => $request->input('app_version'),
            'ip' => $request->ip(),
        ]);

        return response()->json($result['payload'], $result['http_status']);
    }

    /**
     * Request authorization for a new MAC address.
     *
     * @return JsonResponse
     */
    public function requestMacAuth(Request $request, DeviceLicenseService $licenseService)
    {
        $request->validate([
            'mac_address' => 'required|string',
            'platform' => 'nullable|string|in:windows,android,ios',
            'device_name' => 'nullable|string|max:120',
        ]);

        $user = $request->user();
        if ((bool) $user->is_blocked || ($user->strikes ?? 0) >= 100) {
            return response()->json([
                'success' => false,
                'message' => 'Tu cuenta ha sido bloqueada temporalmente por políticas de seguridad.',
                'is_blocked' => true,
            ], 403);
        }

        $licenseService->registerPendingDevice(
            $user,
            (string) $request->mac_address,
            $request->input('platform'),
            $request->input('device_name')
        );

        return response()->json([
            'success' => true,
            'message' => 'Solicitud de autorización enviada al administrador.',
        ]);
    }

    /**
     * Register a security strike for the authenticated user from Electron.
     *
     * @return JsonResponse
     */
    public function registerStrike(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error'], 401);
        }

        $action = (string) $request->input('action', 'Unknown');
        $details = (string) $request->input('details', 'Electron App');
        $feedbackMode = $request->boolean('feedback_mode') || $request->boolean('feedbackMode');

        $context = [
            'key' => $request->input('key'),
            'code' => $request->input('code'),
            'combo' => $request->input('combo'),
            'modifiers' => $request->input('modifiers', []),
            'event_type' => $request->input('event_type'),
            'screen' => $request->input('screen'),
            'screen_type' => $request->input('screen_type'),
            'course' => $request->input('course'),
            'resource' => $request->input('resource'),
            'location_detail' => $request->input('location_detail'),
            'url' => $request->input('url'),
            'client' => $request->input('client', 'Electron'),
            'os' => $request->input('os'),
            'source' => 'v2',
        ];

        $result = app(StrikeService::class)->register($user, $action, $details, $feedbackMode, $context);

        return response()->json(array_merge($result, [
            'is_blocked' => $result['blocked'],
        ]));
    }

    /**
     * Get recent strikes and severity metrics for the locked view.
     *
     * @return JsonResponse
     */
    public function getLockedDetails(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 401);
        }

        $history = UserStrikeHistory::where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        $recentHistory = UserStrikeHistory::where('user_id', $user->id)
            ->latest()
            ->take(10)
            ->get();

        $totalSeverity = 0;
        $itemsCount = 0;

        foreach ($recentHistory as $h) {
            $act = $h->action;
            $pts = 10; // BASE

            if (in_array($act, ['Copy', 'Cut', 'Paste', 'PrintScreen', 'Save', 'View Source', 'DevTools', 'F12', 'Mobile Screenshot', 'Screen Recording', 'Mac Screenshot'])) {
                $pts = 100;
            } elseif ($act === 'Right Click') {
                $pts = 50;
            } elseif (in_array($act, ['Shift', 'Restricted Key / Modifier'])) {
                $pts = 10;
            } elseif (strpos($act, 'Volume') !== false) {
                $pts = 0;
            }

            $totalSeverity += $pts;
            $itemsCount++;
        }

        $avgSeverity = $itemsCount > 0 ? $totalSeverity / $itemsCount : 0;

        $isGraveBlock = $recentHistory->contains(function ($h) {
            return StrikeDetails::decode($h->details, $h->action)['grave_block'];
        });

        if ($isGraveBlock) {
            $avgSeverity = 100;
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'nombre_completo' => $user->nombre_completo,
                'is_blocked' => $user->is_blocked,
                'strikes' => $user->strikes,
            ],
            'avg_severity' => $avgSeverity,
            'is_grave_block' => $isGraveBlock,
            'history' => $history,
        ]);
    }

    private function isMobileDeviceId(string $deviceId): bool
    {
        return (bool) preg_match('/^mob-(and|ios)-[a-z0-9_-]{8,56}$/', $deviceId);
    }

    private function revokeFallbackTokensForUser(int $userId): void
    {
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
            if ((int) $uid === $userId) {
                \Illuminate\Support\Facades\Cache::forget('electron_api_token:'.$tok);
                unset($decoded['tokens'][$tok]);
                $changed = true;
            }
        }

        if ($changed) {
            @file_put_contents($file, json_encode($decoded, JSON_PRETTY_PRINT), LOCK_EX);
        }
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
