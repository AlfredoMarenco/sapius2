<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Mail\SoporteTecnicoEmail;
use App\Services\UserPermanentDeletionService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, UserPermanentDeletionService $deletionService): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasRole('alumno') && ! $user->hasRole('admin')) {
            abort(403, 'Los alumnos no pueden eliminar su cuenta.');
        }

        Auth::logout();

        $deletionService->deletePermanently($user, $user, [
            'allow_self' => true,
            'force_with_enrollments' => true,
            'send_confirmation_email' => false,
        ]);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Send a formal ARCO account deletion request to support.
     */
    public function requestDeletion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'motivo' => 'nullable|string|max:1000',
        ]);

        $user = $request->user();
        $enrollmentsCount = Schema::hasTable('inscripciones')
            ? DB::table('inscripciones')->where('user_id', $user->id)->count()
            : 0;

        $motivo = trim((string) ($validated['motivo'] ?? ''));
        $fecha = now()->format('d/m/Y H:i');

        $datos = [
            'asunto' => 'ELIMINAR CUENTA - SOLICITUD ARCO',
            'mensaje' => "Solicitud formal de eliminación definitiva de cuenta (Derechos ARCO / LFPDPPP):\n\n"
                ."ID de usuario: #{$user->id}\n"
                ."Nombre completo: {$user->nombre_completo}\n"
                ."Usuario: {$user->username}\n"
                ."Correo electrónico: {$user->email}\n"
                ."Inscripciones registradas: {$enrollmentsCount}\n"
                ."Fecha de solicitud: {$fecha}\n\n"
                .'Comentarios del alumno: '.($motivo !== '' ? $motivo : 'Sin comentarios adicionales.'),
            'comentario' => $motivo,
            'user_id' => $user->id,
            'user_email' => $user->email,
        ];

        try {
            $supportEmail = config('mail.to_support', 'atencion@sapius.com.mx') ?: 'atencion@sapius.com.mx';
            Mail::to($supportEmail)->send(new SoporteTecnicoEmail($datos));
        } catch (\Throwable $e) {
            Log::error('Error enviando solicitud ARCO de eliminación: '.$e->getMessage(), [
                'user_id' => $user->id,
            ]);

            return redirect()->back()->withErrors([
                'motivo' => 'No se pudo enviar la solicitud en este momento. Por favor escribe directamente a atencion@sapius.com.mx.',
            ]);
        }

        return redirect()->back()->with('status', 'deletion-request-sent');
    }
}
