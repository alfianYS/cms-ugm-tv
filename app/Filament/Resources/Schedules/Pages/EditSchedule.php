<?php

namespace App\Filament\Resources\Schedules\Pages;

use App\Filament\Resources\Schedules\ScheduleResource;
use App\Models\Screen;
use App\Services\ScheduleService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class EditSchedule extends EditRecord
{
    protected static string $resource = ScheduleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(ScheduleService::class)->update(
            $record,
            Screen::query()->findOrFail($data['screen_id']),
            Carbon::parse($data['start_at']),
            Carbon::parse($data['end_at']),
            Auth::user(),
        );
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
