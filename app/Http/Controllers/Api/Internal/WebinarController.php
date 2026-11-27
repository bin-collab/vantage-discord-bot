<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\Webinar;
use App\Services\Content\WebinarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebinarController extends Controller
{
    public function __construct(public WebinarService $webinarService) {}

    public function register(Request $request, Webinar $webinar): JsonResponse
    {
        $validated = $request->validate([
            'discord_user_id' => ['required', 'string', 'max:32'],
            'username' => ['nullable', 'string', 'max:255'],
        ]);

        $reg = $this->webinarService->registerPartner(
            webinar: $webinar,
            discordUserId: $validated['discord_user_id'],
            username: $validated['username'] ?? null,
        );

        return response()->json([
            'acknowledged' => true,
            'registration_id' => $reg->getKey(),
            'webinar_title' => $webinar->title,
        ]);
    }

    public function checkin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guild_id' => ['nullable', 'string', 'max:32'],
            'discord_user_id' => ['required', 'string', 'max:32'],
            'webinar_id' => ['nullable', 'integer', 'exists:webinars,id'],
        ]);

        $webinar = isset($validated['webinar_id'])
            ? Webinar::query()->find($validated['webinar_id'])
            : $this->webinarService->resolveActiveWebinarForCheckin($validated['guild_id'] ?? null);

        if ($webinar === null) {
            return response()->json([
                'acknowledged' => false,
                'message' => '当前没有正在进行的网络研讨会可供签到。',
            ], 404);
        }

        $attendance = $this->webinarService->recordAttendance(
            webinar: $webinar,
            discordUserId: $validated['discord_user_id'],
            source: 'discord_checkin',
        );

        return response()->json([
            'acknowledged' => true,
            'attendance_id' => $attendance->getKey(),
            'webinar_title' => $webinar->title,
        ]);
    }
}
