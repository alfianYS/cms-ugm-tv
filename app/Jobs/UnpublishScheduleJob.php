<?php

namespace App\Jobs;

use App\Contracts\SignagePublisher;
use App\Enums\SyncStatus;
use App\Models\Schedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class UnpublishScheduleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $scheduleId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(SignagePublisher $publisher): void
    {
        $schedule = Schedule::query()->findOrFail($this->scheduleId);
        try {
            $publisher->unpublish($schedule);
            $schedule->forceFill(['last_error' => null, 'sync_status' => SyncStatus::Cancelled])->save();
            activity()->performedOn($schedule)->withProperties([
                'sync_status' => SyncStatus::Cancelled->value,
                'layout_id' => $schedule->xibo_layout_id,
                'event_id' => $schedule->xibo_event_id,
            ])->log('Schedule unpublished');
        } catch (Throwable $exception) {
            $schedule->forceFill(['sync_status' => SyncStatus::Failed, 'last_error' => $exception->getMessage()])->save();
            activity()->performedOn($schedule)->withProperties([
                'sync_status' => SyncStatus::Failed->value,
                'error' => $exception->getMessage(),
            ])->log('Schedule withdrawal attempt failed');
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $schedule = Schedule::query()->find($this->scheduleId);
        if (! $schedule) {
            return;
        }
        $schedule->forceFill(['sync_status' => SyncStatus::Failed, 'last_error' => $exception?->getMessage()])->save();
        activity()->performedOn($schedule)->withProperties([
            'sync_status' => SyncStatus::Failed->value,
            'error' => $schedule->last_error,
        ])->log('Schedule withdrawal exhausted retries');
    }
}
