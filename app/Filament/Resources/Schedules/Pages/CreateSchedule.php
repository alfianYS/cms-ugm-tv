<?php

namespace App\Filament\Resources\Schedules\Pages;

use App\Filament\Resources\Schedules\ScheduleResource;
use App\Models\ContentRequest;
use App\Models\Screen;
use App\Services\ScheduleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class CreateSchedule extends CreateRecord
{
    protected static string $resource = ScheduleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(ScheduleService::class)->create(
            ContentRequest::query()->findOrFail($data['content_request_id']),
            Screen::query()->findOrFail($data['screen_id']),
            Carbon::parse($data['start_at']),
            Carbon::parse($data['end_at']),
            Auth::user(),
        );
    }
}
