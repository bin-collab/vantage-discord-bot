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
                ->label(__('tickets.ticket.actions.export_csv'))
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
                            __('tickets.ticket.csv.ticket_number'),
                            __('tickets.ticket.csv.subject'),
                            __('tickets.ticket.csv.category'),
                            __('tickets.ticket.csv.status'),
                            __('tickets.ticket.csv.priority'),
                            __('tickets.ticket.csv.partner'),
                            __('tickets.ticket.csv.discord_user_id'),
                            __('tickets.ticket.csv.channel'),
                            __('tickets.ticket.csv.assignee'),
                            __('tickets.ticket.csv.source'),
                            __('tickets.ticket.csv.first_response_at'),
                            __('tickets.ticket.csv.sla_due_at'),
                            __('tickets.ticket.csv.created_at'),
                            __('tickets.ticket.csv.closed_at'),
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
                                $ticket->assignee?->name ?? __('tickets.ticket.fields.unassigned'),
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
