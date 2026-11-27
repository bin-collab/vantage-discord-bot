<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\StaffRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $currentUser = auth()->user();
        $selectedRoleIds = $this->data['roles'] ?? [];

        if (! ($currentUser instanceof User && $currentUser->isOwner())) {
            $ownerRoleId = Role::query()->where('slug', StaffRole::Owner->value)->value('id');
            if ($ownerRoleId !== null && in_array($ownerRoleId, $selectedRoleIds, false)) {
                throw ValidationException::withMessages([
                    'data.roles' => '只有最高管理员 (Owner) 可以分配 Owner 角色。',
                ]);
            }
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var User $record */
        $record = $this->record;

        app(AuditLogger::class)->record(
            action: 'staff.created',
            resourceType: User::class,
            resourceId: (string) $record->getKey(),
            after: [
                'email' => $record->email,
                'is_active' => $record->is_active,
                'roles' => $record->roles()->pluck('slug')->all(),
            ],
        );
    }
}
