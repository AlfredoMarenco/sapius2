<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DeviceLicenseService;
use App\Services\PublicSiteSettingsService;
use App\Support\MobileStreamToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class MobileAppController extends Controller
{
    public function appInfo(PublicSiteSettingsService $settingsService): JsonResponse
    {
        $appsSettings = $settingsService->getGroup('apps_licenses');
        $storeUrl = trim((string) ($appsSettings['android_play_store_url'] ?? ''));
        $latestVersion = trim((string) ($appsSettings['android_version'] ?? ''));

        return response()->json([
            'success' => true,
            'data' => [
                'min_version' => (string) env('MOBILE_MIN_VERSION', '1.0.0'),
                'latest_version' => $latestVersion !== '' ? $latestVersion : (string) env('MOBILE_LATEST_VERSION', '1.0.0'),
                'android_store_url' => $storeUrl !== '' ? $storeUrl : (string) env('MOBILE_ANDROID_STORE_URL', 'https://play.google.com/store/apps/details?id=mx.com.sapius.mobile'),
                'ios_store_url' => (string) env('MOBILE_IOS_STORE_URL', 'https://sapius.com.mx'),
                'apk_direct_url' => (string) env('MOBILE_APK_DIRECT_URL', 'https://sapius.com.mx/updates/mobile/sapius-mobile.apk'),
            ],
        ]);
    }

    public function streamToken(Request $request, DeviceLicenseService $licenseService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 401);
        }

        if ($user->activo !== 'si') {
            return response()->json([
                'success' => false,
                'message' => 'Cuenta desactivada.',
            ], 403);
        }

        if ((bool) $user->is_blocked || ($user->strikes ?? 0) >= 100) {
            return response()->json([
                'success' => false,
                'message' => 'Cuenta bloqueada por violación de seguridad.',
                'is_blocked' => true,
            ], 403);
        }

        $mac = strtolower(trim((string) $request->header('X-Sapius-MAC', '')));

        if ($user->hasRole('alumno')) {
            if ($mac === '' || ! $licenseService->isDeviceAuthorized($user, $mac)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dispositivo no autorizado.',
                    'is_blocked' => false,
                ], 403);
            }
        }

        $currentToken = (Schema::hasColumn('users', 'api_token') && ! empty($user->api_token))
            ? (string) $user->api_token
            : (string) $request->bearerToken();

        $issued = MobileStreamToken::issue((int) $user->id, $currentToken, $mac);

        return response()->json([
            'success' => true,
            'data' => $issued,
        ]);
    }
}
