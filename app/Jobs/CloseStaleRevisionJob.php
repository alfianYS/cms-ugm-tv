<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CloseStaleRevisionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(?ContentWorkflowService $workflow = null): void
    {
        $workflow ??= app(ContentWorkflowService::class);
        $days = max(1, (int) config('revision.autoclose_days', 7));
        ContentRequest::query()->where('status', ContentStatus::RevisionRequested)
            ->where('revision_requested_at', '<=', now()->subDays($days))
            ->select('id')->orderBy('id')->get()
            ->each(fn (ContentRequest $request) => $workflow->transition($request, ContentStatus::Cancelled));
    }
}
