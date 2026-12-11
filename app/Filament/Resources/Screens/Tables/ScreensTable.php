<?php

namespace App\Filament\Resources\Screens\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ScreensTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama layar')->searchable()->sortable(),
                TextColumn::make('location')->label('Lokasi')->placeholder('—'),
                TextColumn::make('xibo_display_id')->label('Display Xibo')->placeholder('Belum disinkronkan'),
                TextColumn::make('resolution_width')->label('Resolusi')->formatStateUsing(fn ($state, $record): string => $state && $record->resolution_height ? "{$state} × {$record->resolution_height}" : '—'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('last_synced_at')->label('Sinkronisasi terakhir')->dateTime()->placeholder('Belum pernah'),
            ])
            ->recordActions([EditAction::make()]);
    }
}
