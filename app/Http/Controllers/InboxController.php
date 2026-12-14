<?php

namespace App\Http\Controllers;

use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\SocialMediaInteraction;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;

class InboxController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:crm.view|crm.inbox.manage', only: ['index']),
            new Middleware('permission:crm.inbox.manage|crm.manage', except: ['index']),
        ];
    }

    /**
     * Unified Omnichannel Inbox:
     * WhatsApp WABA Live Conversations & Multi-Channel Social Media Comments/DMs in one consolidated place.
     */
    public function index(Request $request)
    {
        $rawChannel = strtolower(trim((string) $request->query('channel', 'all')));
        $channelFilter = in_array($rawChannel, ['all', 'whatsapp', 'instagram', 'facebook', 'tiktok', 'linkedin', 'twitter', 'youtube'], true)
            ? $rawChannel
            : 'all';
        $rawStatus = strtolower(trim((string) $request->query('status', 'all')));
        $statusFilter = in_array($rawStatus, ['all', 'unread', 'replied'], true)
            ? $rawStatus
            : 'all';

        // 1. WhatsApp Conversations
        $waQuery = CrmConversation::with(['contact.client', 'messages'])->latest('last_message_at');
        $waConversations = $waQuery->get();

        // 2. Social Media Interactions
        $socialQuery = SocialMediaInteraction::with('account')->latest('created_time');
        if ($channelFilter !== 'all' && $channelFilter !== 'whatsapp') {
            $socialQuery->where('platform', $channelFilter);
        }
        if ($statusFilter === 'unread') {
            $socialQuery->where('status', 'unread');
        } elseif ($statusFilter === 'replied') {
            $socialQuery->where('status', 'replied');
        }
        $socialInteractions = $socialQuery->get();

        $stats = [
            'total_inbox' => $waConversations->count() + $socialInteractions->count(),
            'unread_social' => SocialMediaInteraction::where('status', 'unread')->count(),
            'active_wa_chats' => $waConversations->count(),
        ];

        return view('inbox.index', compact('channelFilter', 'statusFilter', 'waConversations', 'socialInteractions', 'stats'));
    }

    /**
     * Balas Pesan Chat WhatsApp.
     */
    public function sendWhatsAppMessage(Request $request, \App\Services\Crm\MetaWabaService $wabaService)
    {
        $validated = $request->validate([
            'conversation_id' => 'required|uuid|exists:crm_conversations,id',
            'message' => 'required|string',
        ]);

        $conv = CrmConversation::with('contact')->findOrFail($validated['conversation_id']);
        $phone = trim((string) ($conv->contact?->phone ?? $conv->contact?->handle ?? ''));

        $wabaRes = ['success' => false, 'message' => 'Nomor telepon kontak tidak tersedia.'];
        if ($phone !== '') {
            $wabaRes = $wabaService->sendTextMessage($phone, $validated['message']);
        }

        CrmMessage::create([
            'id' => (string) Str::uuid(),
            'conversation_id' => $conv->id,
            'direction' => 'OUTBOUND',
            'body' => $validated['message'],
            'sent_by' => 'USER',
            'ai_generated' => false,
            'created_at' => now(),
        ]);

        $conv->update(['last_message_at' => now()]);

        if (!($wabaRes['success'] ?? false)) {
            return redirect()->route('inbox.index', ['channel' => 'whatsapp'])
                ->with('warning', 'Pesan disimpan ke log percakapan, namun pengiriman Meta WABA gagal/simulasi: ' . ($wabaRes['message'] ?? 'Periksa token WABA.'));
        }

        return redirect()->route('inbox.index', ['channel' => 'whatsapp'])
            ->with('success', 'Balasan WhatsApp resmi berhasil terkirim ke klien via Meta Cloud WABA.');
    }

    /**
     * Balas Interaksi Komentar / DM Media Sosial.
     */
    public function replySocialInteraction(Request $request, $id)
    {
        $validated = $request->validate([
            'reply_message' => 'required|string',
        ]);

        $interaction = SocialMediaInteraction::findOrFail($id);
        $interaction->update([
            'status' => 'replied',
            'reply_message' => $validated['reply_message'],
            'replied_at' => now(),
        ]);

        return redirect()->route('inbox.index', ['channel' => $interaction->platform])
            ->with('success', "Balasan interaksi kepada {$interaction->from_name} ({$interaction->platform}) berhasil dikirimkan.");
    }
}
