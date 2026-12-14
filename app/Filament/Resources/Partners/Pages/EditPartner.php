<?php

namespace App\Filament\Resources\Partners\Pages;

use App\Filament\Resources\Partners\PartnerResource;
use App\Models\Partner;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordSyncService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Throwable;

class EditPartner extends EditRecord
{
    protected static string $resource = PartnerResource::class;

    /**
     * @var array<string, mixed>
     */
    protected array $beforeSnapshot = [];

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Partner $record */
        $record = $this->record;
        $this->beforeSnapshot = [
            'partner_level_id' => $record->partner_level_id,
            'verification_status' => $record->verification_status->value,
            'member_status' => $record->member_status->value,
        ];

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Partner $record */
        $record = $this->record;

        /** @var User|null $actor */
        $actor = auth()->user();

        app(AuditLogger::class)->record(
            action: 'partner.updated',
            resourceType: Partner::class,
            resourceId: (string) $record->getKey(),
            before: $this->beforeSnapshot,
            after: [
                'partner_level_id' => $record->partner_level_id,
                'verification_status' => $record->verification_status->value,
                'member_status' => $record->member_status->value,
            ],
            actor: $actor,
        );

        if (($this->beforeSnapshot['partner_level_id'] ?? null) !== $record->partner_level_id) {
            try {
                app(DiscordSyncService::class)->syncPartnerRoles($record, $actor);
                Notification::make()->title(__('members.partner.notifications.target_roles_synced'))->success()->send();
            } catch (Throwable $exception) {
                Notification::make()->title(__('members.partner.notifications.roles_sync_failed'))->body($exception->getMessage())->warning()->send();
            }
        }
    }
}
