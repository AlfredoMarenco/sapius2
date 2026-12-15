<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportKbArticle;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Notifications\SupportTicketRepliedNotification;
use App\Services\SupportBot\SupportKnowledgeBaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SupportCenterController extends Controller
{
    public function index(Request $request, SupportKnowledgeBaseService $kbService): Response
    {
        $kbService->ensureSeeded();

        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $ticketsQuery = SupportTicket::query()
            ->with([
                'user:id,nombre,apellido,email,strikes,is_blocked,validado,mac_address,pending_mac_address',
                'replies.user:id,nombre,apellido',
                'conversation.messages',
            ])
            ->latest('id');

        if ($status !== '' && $status !== 'all') {
            $ticketsQuery->where('status', $status);
        }

        if ($search !== '') {
            $ticketsQuery->where(function ($q) use ($search): void {
                $q->where('folio', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search): void {
                        $uq->where('email', 'like', "%{$search}%")
                            ->orWhere('nombre', 'like', "%{$search}%")
                            ->orWhere('apellido', 'like', "%{$search}%");
                    });
            });
        }

        $tickets = $ticketsQuery->take(60)->get();
        $articles = SupportKbArticle::query()
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return Inertia::render('Admin/Support/Index', [
            'tickets' => $tickets,
            'articles' => $articles,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
            'stats' => [
                'open' => SupportTicket::query()->where('status', 'open')->count(),
                'answered' => SupportTicket::query()->where('status', 'answered')->count(),
                'resolved' => SupportTicket::query()->whereIn('status', ['resolved', 'closed'])->count(),
                'active_articles' => SupportKbArticle::query()->where('is_active', true)->count(),
            ],
        ]);
    }

    public function replyTicket(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|min:2|max:4000',
            'status' => 'nullable|in:answered,resolved,closed',
        ]);

        $admin = $request->user();
        $newStatus = $validated['status'] ?? 'answered';

        SupportTicketReply::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $admin->id,
            'is_admin' => true,
            'message' => trim($validated['message']),
        ]);

        $ticket->update([
            'status' => $newStatus,
            'assigned_admin_id' => $admin->id,
            'last_reply_at' => now(),
            'resolved_at' => in_array($newStatus, ['resolved', 'closed'], true) ? now() : null,
        ]);

        if ($ticket->user) {
            $ticket->user->notify(new SupportTicketRepliedNotification($ticket, trim($validated['message'])));
        }

        return redirect()->back()->with('success', "Respuesta enviada al ticket {$ticket->folio}.");
    }

    public function updateTicketStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:open,answered,resolved,closed',
        ]);

        $ticket->update([
            'status' => $validated['status'],
            'resolved_at' => in_array($validated['status'], ['resolved', 'closed'], true) ? now() : null,
        ]);

        return redirect()->back()->with('success', "Estatus de {$ticket->folio} actualizado.");
    }

    public function storeKb(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => 'required|string|max:60',
            'title' => 'required|string|min:3|max:255',
            'keywords' => 'nullable|string|max:1000',
            'content' => 'required|string|min:10',
            'action_label' => 'nullable|string|max:120',
            'action_url' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'position' => 'nullable|integer|min:0',
        ]);

        $baseSlug = Str::slug($validated['title']);
        $slug = $baseSlug !== '' ? $baseSlug : 'articulo-'.Str::random(6);
        if (SupportKbArticle::query()->where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(4));
        }

        SupportKbArticle::query()->create([
            'slug' => $slug,
            'category' => $validated['category'],
            'title' => $validated['title'],
            'keywords' => $validated['keywords'] ?? '',
            'content' => $validated['content'],
            'action_label' => $validated['action_label'] ?: null,
            'action_url' => $validated['action_url'] ?: null,
            'is_active' => $validated['is_active'] ?? true,
            'position' => $validated['position'] ?? (SupportKbArticle::query()->max('position') + 1),
        ]);

        return redirect()->back()->with('success', 'Artículo agregado a la Base de Conocimiento.');
    }

    public function updateKb(Request $request, SupportKbArticle $article): RedirectResponse
    {
        $validated = $request->validate([
            'category' => 'required|string|max:60',
            'title' => 'required|string|min:3|max:255',
            'keywords' => 'nullable|string|max:1000',
            'content' => 'required|string|min:10',
            'action_label' => 'nullable|string|max:120',
            'action_url' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'position' => 'nullable|integer|min:0',
        ]);

        $article->update([
            'category' => $validated['category'],
            'title' => $validated['title'],
            'keywords' => $validated['keywords'] ?? '',
            'content' => $validated['content'],
            'action_label' => $validated['action_label'] ?: null,
            'action_url' => $validated['action_url'] ?: null,
            'is_active' => $validated['is_active'] ?? true,
            'position' => $validated['position'] ?? $article->position,
        ]);

        return redirect()->back()->with('success', 'Artículo actualizado correctamente.');
    }

    public function destroyKb(SupportKbArticle $article): RedirectResponse
    {
        $article->delete();

        return redirect()->back()->with('success', 'Artículo eliminado.');
    }

    public function seedKb(SupportKnowledgeBaseService $kbService): RedirectResponse
    {
        $kbService->ensureSeeded();

        return redirect()->back()->with('success', 'Base de Conocimiento verificada.');
    }
}
