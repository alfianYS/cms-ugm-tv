<?php

namespace App\Filament\Resources\Screens\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Toggle;
use Filament\Schemas\Schema;

class ScreenForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama layar')->required()->maxLength(255),
            TextInput::make('xibo_display_id')->label('ID display Xibo')->maxLength(255),
            TextInput::make('xibo_display_group_id')->label('ID grup display Xibo')->maxLength(255),
            TextInput::make('xibo_resolution_id')->label('ID resolusi Xibo')->maxLength(255),
            TextInput::make('location')->label('Lokasi')->maxLength(255),
            TextInput::make('resolution_width')->label('Lebar resolusi')->numeric()->minValue(1),
            TextInput::make('resolution_height')->label('Tinggi resolusi')->numeric()->minValue(1),
            Select::make('orientation')->label('Orientasi')->options(['landscape' => 'Lanskap', 'portrait' => 'Potret'])->required(),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }
}
