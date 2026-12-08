<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\DiscordChannel;
use App\Models\Ticket;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('导出 CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): StreamedResponse {
                    $tickets = $this->getFilteredSortedTableQuery()
                        ->with(['category:id,name', 'assignee:id,name', 'partner:id,username'])
                        ->get();

                    $channelIds = $tickets->pluck('discord_channel_id')->filter()->unique()->values()->all();
                    $channelNames = $channelIds !== []
                        ? DiscordChannel::query()->whereIn('channel_id', $channelIds)->pluck('name', 'channel_id')->all()
                        : [];

                    $filename = 'tickets-'.now('Asia/Shanghai')->format('Ymd-His').'.csv';

                    return response()->streamDownload(function () use ($tickets, $channelNames): void {
                        $handle = fopen('php://output', 'w');
                        if ($handle === false) {
                            return;
                        }

                        // UTF-8 BOM for Excel compatibility.
                        fwrite($handle, "\xEF\xBB\xBF");

                        fputcsv($handle, [
                            '工单编号',
                            '主题',
                            '分类',
                            '状态',
                            '优先级',
                            '合作伙伴',
                            'Discord User ID',
                            '所在频道',
                            '当前处理人',
                            '来源',
                            '首次响应时间',
                            'SLA 截止时间',
                            '创建时间',
                            '关闭时间',
                        ]);

                        /** @var Ticket $ticket */
                        foreach ($tickets as $ticket) {
                            $channelId = $ticket->discord_channel_id;
                            $channelLabel = filled($channelId)
                                ? ('#'.($channelNames[$channelId] ?? $channelId))
                                : '';

                            fputcsv($handle, [
                                $ticket->ticket_number,
                                $ticket->subject,
                                $ticket->category?->name ?? '',
                                $ticket->status->label(),
                                $ticket->priority->label(),
                                $ticket->partner?->username ?? '',
                                $ticket->discord_user_id ?? '',
                                $channelLabel,
                                $ticket->assignee?->name ?? '未分配',
                                $ticket->source ?? '',
                                $ticket->first_response_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') ?? '',
                                $ticket->sla_due_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') ?? '',
                                $ticket->created_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') ?? '',
                                $ticket->closed_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') ?? '',
                            ]);
                        }

                        fclose($handle);
                    }, $filename, [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                    ]);
                }),
            CreateAction::make(),
        ];
    }
}
