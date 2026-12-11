<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    protected array $rolesBeforeSave = [];

    protected function beforeSave(): void
    {
        $this->rolesBeforeSave = $this->record->getRoleNames()->sort()->values()->all();
    }

    protected function afterSave(): void
    {
        $rolesAfterSave = $this->record->getRoleNames()->sort()->values()->all();

        activity('user-management')
            ->causedBy(auth()->user())
            ->performedOn($this->record)
            ->withProperties([
                'action' => 'user_updated',
                'roles' => ['old' => $this->rolesBeforeSave, 'new' => $rolesAfterSave],
            ])
            ->log('Data dan role pengguna diperbarui');
    }
}
