<?php

namespace App\Filament\Resources\Pages;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListContentRequests extends ListRecords
{
    protected static string $resource = ContentRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Buat permintaan')];
    }

    protected function getTableActions(): array
    {
        return [
            Action::make('submit')->label('Kirim')->visible(fn ($record): bool => in_array($record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true))
                ->action(fn ($record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Submitted, Auth::user())),
            Action::make('cancel')->label('Batalkan')->visible(fn ($record): bool => $record->user_id === Auth::id() && in_array($record->status, [ContentStatus::Draft, ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::RevisionRequested, ContentStatus::Approved], true))
                ->action(fn ($record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Cancelled, Auth::user())),
        ];
    }
}
