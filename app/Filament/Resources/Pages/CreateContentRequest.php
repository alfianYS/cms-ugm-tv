<?php

namespace App\Filament\Resources\Pages;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource;
use App\Models\ContentRequest;
use App\Services\MediaUploadService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class CreateContentRequest extends CreateRecord
{
    protected static string $resource = ContentRequestResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(Auth::user()?->hasRole('pengaju'), 403);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = Auth::id();
        $data['status'] = ContentStatus::Draft;

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $file = $data['media_upload'] ?? null;
        unset($data['media_upload']);
        $record = ContentRequest::create($data);

        if ($file instanceof TemporaryUploadedFile) {
            app(MediaUploadService::class)->replace($record, $file);
        }

        return $record;
    }
}
