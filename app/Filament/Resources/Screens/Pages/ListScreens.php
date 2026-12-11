<?php

namespace App\Filament\Resources\Screens\Pages;

use App\Contracts\SignagePublisher;
use App\Filament\Resources\Screens\ScreenResource;
use App\Models\Screen;
use App\Services\ScreenManagementService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ListScreens extends ListRecords
{
    protected static string $resource = ScreenResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => Auth::user()?->can('create', Screen::class) ?? false),
            Action::make('syncFromXibo')
                ->label('Sinkron dari Xibo')->icon('heroicon-o-arrow-path')
                ->visible(fn (): bool => Auth::user()?->hasRole('admin') ?? false)
                ->action(function (): void {
                    try {
                        $screens = app(ScreenManagementService::class)->syncFromXibo(Auth::user(), app(SignagePublisher::class));
                        Notification::make()->title(count($screens).' layar disinkronkan dari Xibo.')->success()->send();
                    } catch (Throwable $exception) {
                        Notification::make()->title('Sinkronisasi layar gagal')->body($exception->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
