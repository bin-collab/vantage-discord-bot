<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\DiscordServer;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Ticket\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(public TicketService $ticketService) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guild_id' => ['nullable', 'string', 'max:32'],
            'channel_id' => ['nullable', 'string', 'max:32'],
            'thread_id' => ['nullable', 'string', 'max:32'],
            'discord_user_id' => ['required', 'string', 'max:32'],
            'username' => ['nullable', 'string', 'max:255'],
            'category_code' => ['nullable', 'string', 'max:64'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:4000'],
        ]);

        $category = TicketCategory::query()
            ->where('code', $validated['category_code'] ?? 'general_support')
            ->first() ?? TicketCategory::query()->firstOrFail();

        $serverId = filled($validated['guild_id'] ?? null)
            ? DiscordServer::query()->where('guild_id', (string) $validated['guild_id'])->value('id')
            : null;

        $ticket = $this->ticketService->createTicket([
            'server_id' => $serverId,
            'discord_user_id' => $validated['discord_user_id'],
            'discord_channel_id' => $validated['channel_id'] ?? null,
            'discord_thread_id' => $validated['thread_id'] ?? null,
            'category_id' => $category->getKey(),
            'subject' => $validated['subject'],
            'description' => $validated['description'],
            'source' => 'discord',
            'sender_name' => $validated['username'] ?? $validated['discord_user_id'],
            'defer_discord_thread' => true,
        ]);

        $ticket->loadMissing('assignee:id,name,discord_user_id');

        return response()->json([
            'acknowledged' => true,
            'ticket_id' => $ticket->getKey(),
            'ticket_number' => $ticket->ticket_number,
            'category' => $category->name,
            'status' => $ticket->status->value,
            'target_channel_id' => $ticket->discord_channel_id,
            'staff_discord_id' => $ticket->assignee?->discord_user_id,
            'staff_name' => $ticket->assignee?->name,
        ], 201);
    }

    public function attachThread(Request $request, Ticket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'channel_id' => ['nullable', 'string', 'max:32'],
            'thread_id' => ['required', 'string', 'max:32'],
        ]);

        if (filled($ticket->discord_thread_id) && $ticket->discord_thread_id !== $validated['thread_id']) {
            return response()->json([
                'acknowledged' => false,
                'message' => 'Ticket thread is already attached.',
            ], 409);
        }

        $ticket->forceFill([
            'discord_channel_id' => $validated['channel_id'] ?? $ticket->discord_channel_id,
            'discord_thread_id' => $validated['thread_id'],
        ])->save();

        return response()->json([
            'acknowledged' => true,
            'ticket_id' => $ticket->getKey(),
            'discord_channel_id' => $ticket->discord_channel_id,
            'discord_thread_id' => $ticket->discord_thread_id,
        ]);
    }

    public function replyFromThread(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'discord_thread_id' => ['required', 'string', 'max:32'],
            'discord_user_id' => ['required', 'string', 'max:32'],
            'username' => ['nullable', 'string', 'max:255'],
            'discord_message_id' => ['nullable', 'string', 'max:32'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        $ticket = Ticket::query()
            ->where('discord_thread_id', $validated['discord_thread_id'])
            ->with('category:id,is_compliance_only')
            ->first();

        if ($ticket === null) {
            return response()->json(['acknowledged' => false, 'matched' => false]);
        }

        $senderDiscordId = $validated['discord_user_id'];

        if ($ticket->discord_user_id === $senderDiscordId) {
            $entry = $this->ticketService->addReply(
                ticket: $ticket,
                message: $validated['message'],
                senderType: 'partner',
                senderName: $validated['username'] ?? $senderDiscordId,
                isInternal: false,
                discordMessageId: $validated['discord_message_id'] ?? null,
                relayToDiscord: false,
            );

            return response()->json([
                'acknowledged' => true,
                'matched' => true,
                'sender_type' => 'partner',
                'ticket_number' => $ticket->ticket_number,
                'message_id' => $entry->getKey(),
            ]);
        }

        $staffUser = User::query()
            ->where('discord_user_id', $senderDiscordId)
            ->where('is_active', true)
            ->first();

        $requiredPermission = $ticket->category?->is_compliance_only ? 'compliance.manage' : 'tickets.manage';

        if ($staffUser === null || ! $staffUser->hasPermission($requiredPermission)) {
            return response()->json([
                'acknowledged' => false,
                'matched' => true,
                'ignored' => 'non_authorized',
            ], 403);
        }

        $entry = $this->ticketService->addReply(
            ticket: $ticket,
            message: $validated['message'],
            senderType: 'staff',
            staffUser: $staffUser,
            isInternal: false,
            discordMessageId: $validated['discord_message_id'] ?? null,
            relayToDiscord: false,
        );

        return response()->json([
            'acknowledged' => true,
            'matched' => true,
            'sender_type' => 'staff',
            'ticket_number' => $ticket->ticket_number,
            'message_id' => $entry->getKey(),
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'discord_user_id' => ['required', 'string', 'max:32'],
        ]);

        $tickets = Ticket::query()
            ->where('discord_user_id', $validated['discord_user_id'])
            ->with('category:id,name')
            ->latest('id')
            ->limit(10)
            ->get();

        return response()->json([
            'tickets' => $tickets->map(fn (Ticket $ticket): array => [
                'ticket_number' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'category' => $ticket->category?->name,
                'status' => $ticket->status->label(),
                'priority' => $ticket->priority->label(),
                'created_at' => $ticket->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }
}
