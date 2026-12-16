<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Services\Moderation\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModerationController extends Controller
{
    public function __construct(public ModerationService $moderationService) {}

    public function moderateMessage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guild_id' => ['required', 'string', 'max:32'],
            'channel_id' => ['required', 'string', 'max:32'],
            'parent_channel_id' => ['nullable', 'string', 'max:32'],
            'discord_user_id' => ['required', 'string', 'max:32'],
            'username' => ['nullable', 'string', 'max:255'],
            'discord_message_id' => ['nullable', 'string', 'max:32'],
            'content' => ['nullable', 'string'],
            'is_thread' => ['nullable', 'boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['string', 'max:32'],
        ]);

        $decision = $this->moderationService->evaluateMessage($validated);

        return response()->json($decision);
    }
}
