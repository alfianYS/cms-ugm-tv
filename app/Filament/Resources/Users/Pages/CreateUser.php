<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        activity('user-management')->causedBy(auth()->user())->performedOn($this->record)->withProperties(['action' => 'user_created', 'roles' => $this->record->getRoleNames()->all()])->log('Akun pengguna dibuat');
    }
}
