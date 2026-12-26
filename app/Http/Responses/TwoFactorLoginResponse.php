<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user && config('elearning.enforce_single_session', true)) {
            $currentSessionId = $request->hasSession() ? $request->session()->getId() : Session::getId();
            $previousSession = $user->session_id ?? null;

            if ($previousSession && $previousSession !== $currentSessionId) {
                try {
                    Session::getHandler()->destroy($previousSession);
                } catch (\Throwable $e) {
                    // Ignorar si el handler o sesión previa ya no existen
                }
            }

            if (Schema::hasColumn('users', 'session_id')) {
                $user->session_id = $currentSessionId;
            }

            if (Schema::hasColumn('users', 'api_token')) {
                $user->api_token = null;
            }

            if ($user->isDirty()) {
                $user->save();
            }
        }

        return $request->wantsJson()
            ? new JsonResponse(['two_factor' => false], 200)
            : redirect()->intended(route('dashboard'));
    }
}
