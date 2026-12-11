<?php

namespace App\Filament\Resources\Pages;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentChangeService;
use App\Services\MediaUploadService;
use Filament\Actions\Action;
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

    protected function getHeaderActions(): array
    {
        return [Action::make('proposeChange')->label('Ajukan perubahan')->visible(fn (): bool => in_array($this->getRecord()->status, [ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published], true))
            ->action(function (): void {
                $data = $this->form->getState();
                app(ContentChangeService::class)->update($this->record, Auth::user(), $data);
                $file = $data['media_upload'] ?? null;
                if ($file instanceof TemporaryUploadedFile) {
                    app(MediaUploadService::class)->replace($this->record, $file);
                }
                $this->redirect(ContentRequestResource::getUrl('index'));
            })];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['media_upload'], $data['status'], $data['user_id'], $data['reviewed_by']);

        return $data;
    }

    protected function afterSave(): void
    {
        if (in_array($this->record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true)) {
            $file = $this->data['media_upload'] ?? null;
            if ($file instanceof TemporaryUploadedFile) {
                app(MediaUploadService::class)->replace($this->record, $file);
            }
        }
    }
}
