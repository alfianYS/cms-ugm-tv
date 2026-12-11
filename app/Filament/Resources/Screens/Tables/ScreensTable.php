<?php

namespace App\Filament\Resources\Screens\Tables;

use App\Contracts\SignagePublisher;
use App\Models\Screen;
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
                TextColumn::make('xibo_display_group_id')->label('Grup Xibo')->placeholder('—'),
                TextColumn::make('resolution_width')->label('Resolusi')->formatStateUsing(fn ($state, $record): string => $state && $record->resolution_height ? "{$state} × {$record->resolution_height}" : '—'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('last_synced_at')->label('Sinkronisasi terakhir')->dateTime()->placeholder('Belum pernah'),
                TextColumn::make('xibo_display_id')->label('Status Xibo')->formatStateUsing(function ($state, Screen $record): string {
                    if (! $state) {
                        return 'Belum disinkronkan';
                    }

                    try {
                        $display = app(SignagePublisher::class)->listDisplays();
                        $item = collect($display)->firstWhere('display_id', (string) $state);

                        return $item === null ? 'Display tidak ditemukan di Xibo' : (($item['online'] ?? null) ? 'Online' : 'Offline');
                    } catch (\Throwable) {
                        return 'Gagal mengambil status dari Xibo';
                    }
                }),
            ])
            ->recordActions([EditAction::make()]);
    }
}
