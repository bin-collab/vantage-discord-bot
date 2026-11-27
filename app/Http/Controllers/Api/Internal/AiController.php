<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Services\AI\AiFaqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(public AiFaqService $aiFaqService) {}

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guild_id' => ['nullable', 'string', 'max:32'],
            'channel_id' => ['nullable', 'string', 'max:32'],
            'discord_user_id' => ['required', 'string', 'max:32'],
            'username' => ['nullable', 'string', 'max:255'],
            'question' => ['required', 'string', 'max:2000'],
        ]);

        return response()->json($this->aiFaqService->ask($validated));
    }

    public function feedback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'conversation_id' => ['required', 'integer', 'exists:ai_conversations,id'],
            'discord_user_id' => ['required', 'string', 'max:32'],
            'rating' => ['required', 'integer', 'in:-1,1'],
        ]);

        $conversation = AiConversation::query()
            ->whereKey($validated['conversation_id'])
            ->where('discord_user_id', $validated['discord_user_id'])
            ->firstOrFail();

        $conversation->forceFill(['feedback_rating' => $validated['rating']])->save();

        return response()->json(['acknowledged' => true]);
    }
}
