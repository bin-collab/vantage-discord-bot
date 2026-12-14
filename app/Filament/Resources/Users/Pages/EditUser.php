<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @var array<string, mixed>
     */
    protected array $beforeSnapshot = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->after(function (User $record): void {
                    app(AuditLogger::class)->record(
                        action: 'staff.deleted',
                        resourceType: User::class,
                        resourceId: (string) $record->getKey(),
                        before: ['email' => $record->email],
                    );
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $record */
        $record = $this->record;
        $this->beforeSnapshot = [
            'name' => $record->name,
            'email' => $record->email,
            'is_active' => $record->is_active,
            'roles' => $record->roles()->pluck('slug')->all(),
        ];

        $currentUser = auth()->user();
        $selectedRoleIds = $this->data['roles'] ?? [];

        if (! ($currentUser instanceof User && $currentUser->isOwner())) {
            $roles = Role::query()->whereIn('id', $selectedRoleIds)->get();
            foreach ($roles as $role) {
                if (! ($currentUser instanceof User && $currentUser->canDelegateRole($role))) {
                    throw ValidationException::withMessages([
                        'data.roles' => __('system.user.validation.cannot_delegate_role'),
                    ]);
                }
            }
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $record */
        $record = $this->record;

        app(AuditLogger::class)->record(
            action: 'staff.updated',
            resourceType: User::class,
            resourceId: (string) $record->getKey(),
            before: $this->beforeSnapshot,
            after: [
                'name' => $record->name,
                'email' => $record->email,
                'is_active' => $record->is_active,
                'roles' => $record->roles()->pluck('slug')->all(),
            ],
        );
    }
}
