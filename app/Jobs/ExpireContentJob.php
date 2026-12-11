<?php

namespace App\Jobs;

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

class ExpireContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $dueSchedules = Schedule::query()
            ->with('contentRequest')
            ->where('sync_status', SyncStatus::Synced)
            ->where('end_at', '<=', now())
            ->orderBy('id')
            ->get();

        foreach ($dueSchedules as $schedule) {
            $request = $schedule->contentRequest;
            if ($request->status !== ContentStatus::Published) {
                continue;
            }

            $actor = User::query()->find($schedule->created_by);
            if (! $actor) {
                activity()->performedOn($schedule)
                    ->withProperties(['error' => 'Schedule creator no longer exists.'])
                    ->log('Content expiry skipped');

                continue;
            }

            app(ContentWorkflowService::class)->transition($request, ContentStatus::Expired, $actor);
            activity()->performedOn($schedule)->causedBy($actor)->withProperties([
                'content_request_id' => $request->getKey(),
                'end_at' => $schedule->end_at->toIso8601String(),
            ])->log('Scheduled content expired');
        }
    }
}
