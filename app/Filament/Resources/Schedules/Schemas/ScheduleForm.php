<?php

namespace App\Filament\Resources\Schedules\Schemas;

use App\Enums\ContentStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class ScheduleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('content_request_id')->label('Konten')->relationship(
                name: 'contentRequest',
                titleAttribute: 'title',
                modifyQueryUsing: fn ($query) => $query->whereIn('status', [ContentStatus::Approved, ContentStatus::Expired]),
            )->required()->searchable()->preload(),
            Select::make('screen_id')->label('Layar')->relationship(
                name: 'screen',
                titleAttribute: 'name',
                modifyQueryUsing: fn ($query) => $query->where('is_active', true),
            )->required()->searchable()->preload(),
            DateTimePicker::make('start_at')->label('Mulai')->required()->after(now()),
            DateTimePicker::make('end_at')->label('Selesai')->required()->after('start_at'),
        ]);
    }
}
