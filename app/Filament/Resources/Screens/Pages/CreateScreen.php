<?php

namespace App\Filament\Resources\Screens\Pages;

use App\Filament\Resources\Screens\ScreenResource;
use App\Services\ScreenManagementService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateScreen extends CreateRecord
{
    protected static string $resource = ScreenResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(ScreenManagementService::class)->create($data, Auth::user());
    }
}
