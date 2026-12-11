<?php

namespace App\Filament\Resources\Screens\Pages;

use App\Filament\Resources\Screens\ScreenResource;
use App\Models\Screen;
use App\Services\ScreenManagementService;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class EditScreen extends EditRecord
{
    protected static string $resource = ScreenResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(ScreenManagementService::class)->update($record, $data, Auth::user());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deactivate')->label('Nonaktifkan layar')->color('warning')->requiresConfirmation()
                ->visible(fn (Screen $record): bool => $record->is_active && Auth::user()?->can('update', $record))
                ->action(fn (Screen $record) => app(ScreenManagementService::class)->update($record, ['is_active' => false], Auth::user())),
            Action::make('activate')->label('Aktifkan layar')
                ->visible(fn (Screen $record): bool => ! $record->is_active && Auth::user()?->can('update', $record))
                ->action(fn (Screen $record) => app(ScreenManagementService::class)->update($record, ['is_active' => true], Auth::user())),
            Action::make('delete')->label('Hapus')->color('danger')->requiresConfirmation()
                ->visible(fn (Screen $record): bool => Auth::user()?->can('delete', $record) ?? false)
                ->action(function (Screen $record): void {
                    app(ScreenManagementService::class)->delete($record, Auth::user());
                    $this->redirect(ScreenResource::getUrl());
                }),
        ];
    }
}
