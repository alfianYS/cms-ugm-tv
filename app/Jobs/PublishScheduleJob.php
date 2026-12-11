<?php

namespace App\Jobs;

use App\Contracts\SignagePublisher;
use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Models\Schedule;
use App\Models\User;
use App\Services\ContentWorkflowService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class PublishScheduleJob implements ShouldQueue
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
        $schedule = Schedule::query()->with('contentRequest')->findOrFail($this->scheduleId);
        if (in_array($schedule->sync_status, [SyncStatus::Cancelled, SyncStatus::Synced], true)) {
            return;
        }

        try {
            $schedule->loadMissing(['contentRequest.mediaAssets', 'screen']);
            $asset = $schedule->contentRequest->mediaAssets->firstOrFail();
            if (! $schedule->xibo_media_id) {
                $schedule->forceFill(['xibo_media_id' => $publisher->uploadMedia($asset)])->save();
            }
            $result = $publisher->publish($schedule);
            $schedule->forceFill([
                'xibo_layout_id' => $result->layoutId,
                'xibo_event_id' => $result->eventId,
                'sync_status' => SyncStatus::Synced,
                'sync_attempts' => $schedule->sync_attempts + 1,
                'last_error' => null,
                'published_at' => now(),
            ])->save();

            $actor = User::query()->findOrFail($schedule->created_by);
            app(ContentWorkflowService::class)->transition($schedule->contentRequest, ContentStatus::Published, $actor);
            activity()->performedOn($schedule)->causedBy($actor)->withProperties([
                'sync_status' => SyncStatus::Synced->value,
                'playback_validated' => config('signage.driver') === 'fake' ? false : null,
                'driver' => config('signage.driver'),
            ])->log('Schedule published');
        } catch (Throwable $exception) {
            $schedule->increment('sync_attempts');
            $schedule->forceFill(['sync_status' => SyncStatus::Failed, 'last_error' => $exception->getMessage()])->save();
            activity()->performedOn($schedule)->withProperties([
                'sync_status' => SyncStatus::Failed->value,
                'attempt' => $schedule->sync_attempts,
                'error' => $exception->getMessage(),
            ])->log('Schedule publication attempt failed');
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $schedule = Schedule::query()->find($this->scheduleId);
        if (! $schedule || $schedule->sync_status === SyncStatus::Cancelled) {
            return;
        }
        $schedule->forceFill([
            'sync_status' => SyncStatus::Failed,
            'last_error' => $exception?->getMessage() ?? 'Publication failed.',
        ])->save();
        activity()->performedOn($schedule)->withProperties([
            'sync_status' => SyncStatus::Failed->value,
            'error' => $schedule->last_error,
        ])->log('Schedule publication exhausted retries');
    }
}
