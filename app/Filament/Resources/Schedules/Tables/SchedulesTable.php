<?php

namespace App\Filament\Resources\Schedules\Tables;

use App\Enums\SyncStatus;
use App\Models\Schedule;
use App\Services\ScheduleService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class SchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('contentRequest.title')->label('Konten')->searchable(),
                TextColumn::make('screen.name')->label('Layar'),
                TextColumn::make('start_at')->label('Mulai')->dateTime()->sortable(),
                TextColumn::make('end_at')->label('Selesai')->dateTime()->sortable(),
                TextColumn::make('sync_status')->label('Status sinkronisasi')->badge(),
                TextColumn::make('creator.name')->label('Dibuat oleh'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Schedule $record): bool => Auth::user()?->can('update', $record) ?? false),
                Action::make('cancel')
                    ->label('Batalkan jadwal')->color('danger')->requiresConfirmation()
                    ->visible(fn (Schedule $record): bool => (Auth::user()?->can('delete', $record) ?? false) && in_array($record->sync_status, [SyncStatus::Pending, SyncStatus::Synced, SyncStatus::Failed], true))
                    ->action(fn (Schedule $record) => app(ScheduleService::class)->cancel($record, Auth::user())),
            ]);
    }
}
