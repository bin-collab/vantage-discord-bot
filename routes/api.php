<?php

use App\Http\Controllers\Api\Internal\AiController;
use App\Http\Controllers\Api\Internal\BotController;
use App\Http\Controllers\Api\Internal\DiscordSyncController;
use App\Http\Controllers\Api\Internal\ModerationController;
use App\Http\Controllers\Api\Internal\TicketController;
use App\Http\Controllers\Api\Internal\WebinarController;
use App\Http\Middleware\VerifyDiscordBotSignature;
use Illuminate\Support\Facades\Route;

Route::prefix('internal')
    ->middleware([VerifyDiscordBotSignature::class])
    ->group(function (): void {
        Route::middleware(['throttle:internal-bot-high'])->group(function (): void {
            Route::post('/discord/events', [BotController::class, 'ingestEvent'])->name('internal.discord.events');
            Route::post('/discord/member-sync', [DiscordSyncController::class, 'memberSync'])->name('internal.discord.member-sync');
            Route::post('/discord/message-moderate', [ModerationController::class, 'moderateMessage'])->name('internal.discord.message-moderate');
            Route::post('/tickets/reply', [TicketController::class, 'replyFromThread'])->name('internal.tickets.reply');
        });

        Route::middleware(['throttle:internal-bot-standard'])->group(function (): void {
            Route::get('/bot/health', [BotController::class, 'health'])->name('internal.bot.health');
            Route::get('/bot/config', [BotController::class, 'config'])->name('internal.bot.config');
            Route::post('/bot/heartbeat', [BotController::class, 'heartbeat'])->name('internal.bot.heartbeat');
            Route::post('/discord/structure-sync', [DiscordSyncController::class, 'structureSync'])->name('internal.discord.structure-sync');
            Route::post('/ai/ask', [AiController::class, 'ask'])->name('internal.ai.ask');
            Route::post('/ai/feedback', [AiController::class, 'feedback'])->name('internal.ai.feedback');
            Route::post('/tickets', [TicketController::class, 'store'])->name('internal.tickets.store');
            Route::post('/tickets/{ticket}/thread', [TicketController::class, 'attachThread'])->name('internal.tickets.attach-thread');
            Route::get('/tickets/mine', [TicketController::class, 'mine'])->name('internal.tickets.mine');
            Route::post('/webinars/{webinar}/register', [WebinarController::class, 'register'])->name('internal.webinars.register');
            Route::post('/webinars/checkin', [WebinarController::class, 'checkin'])->name('internal.webinars.checkin');
        });
    });
