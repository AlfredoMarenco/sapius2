<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Mail\SoporteTecnicoEmail;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SupportController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $tickets = [];

        if (Schema::hasTable('support_tickets')) {
            $tickets = SupportTicket::query()
                ->with(['replies.user:id,nombre,apellido'])
                ->where('user_id', $user->id)
                ->latest('id')
                ->get();
        }

        return Inertia::render('User/Support/Index', [
            'user' => [
                'name' => $user->nombre_completo ?: $user->name,
                'email' => $user->email,
            ],
            'tickets' => $tickets,
        ]);
    }

    public function send(Request $request)
    {
        $validated = $request->validate([
            'asunto' => 'required|string|max:255',
            'comentario' => 'required|string|min:10',
        ]);

        $user = Auth::user();
        $folio = 'SAP-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));

        if (Schema::hasTable('support_tickets')) {
            SupportTicket::query()->create([
                'folio' => $folio,
                'user_id' => $user->id,
                'category' => 'general',
                'subject' => $validated['asunto'],
                'description' => $validated['comentario'],
                'status' => 'open',
                'priority' => $user->is_blocked ? 'high' : 'normal',
                'last_reply_at' => now(),
            ]);
        }

        $datos = [
            'asunto' => "[{$folio}] {$validated['asunto']}",
            'mensaje' => "Alumno: {$user->nombre_completo} ({$user->email})\nFolio: {$folio}\n\n".$validated['comentario'],
            'comentario' => $validated['comentario'],
            'user_id' => $user->id,
            'user_email' => $user->email,
        ];

        try {
            $supportEmail = config('mail.to_support', 'atencion@sapius.com.mx') ?: 'atencion@sapius.com.mx';
            Mail::to($supportEmail)->send(new SoporteTecnicoEmail($datos));
        } catch (\Throwable $e) {
            Log::error('Error enviando SoporteTecnicoEmail: '.$e->getMessage(), [
                'user_id' => $user->id,
                'asunto' => $validated['asunto'],
            ]);
        }

        return redirect()->back()->with('success', "¡Gracias! Tu ticket {$folio} ha sido registrado y enviado a nuestro equipo de soporte.");
    }
}
