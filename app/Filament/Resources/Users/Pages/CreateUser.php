<?php

namespace App\Filament\Resources\Users\Pages;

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
            $roles = Role::query()->whereIn('id', $selectedRoleIds)->get();
            foreach ($roles as $role) {
                if (! ($currentUser instanceof User && $currentUser->canDelegateRole($role))) {
                    throw ValidationException::withMessages([
                        'data.roles' => '无权分配超出自身权限范围的角色。',
                    ]);
                }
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
