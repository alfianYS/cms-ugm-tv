<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\ContentRequestResource;
use App\Services\MediaUploadService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class EditContentRequest extends EditRecord
{
    protected static string $resource = ContentRequestResource::class;

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        abort_unless((int) $this->getRecord()->user_id === (int) Auth::id(), 403);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['media_upload'], $data['status'], $data['user_id'], $data['reviewed_by']);

        return $data;
    }

    protected function afterSave(): void
    {
        $file = $this->data['media_upload'] ?? null;
        if ($file instanceof TemporaryUploadedFile) {
            app(MediaUploadService::class)->replace($this->record, $file);
        }
    }
}
