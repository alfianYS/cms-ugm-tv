<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Models\ContentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentChangeService
{
    public function update(ContentRequest $request, User $actor, array $attributes): ContentRequest
    {
        return DB::transaction(function () use ($request, $actor, $attributes): ContentRequest {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ((int) $locked->user_id !== (int) $actor->getKey() || ! $actor->hasRole('pengaju')) {
                throw ValidationException::withMessages(['content_request' => 'Anda tidak berwenang mengubah permintaan ini.']);
            }
            if (! in_array($locked->status, [ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published], true)) {
                throw ValidationException::withMessages(['content_request' => 'Permintaan ini tidak dapat diajukan untuk perubahan.']);
            }
            $allowed = array_intersect_key($attributes, array_flip(['title', 'description', 'requested_start_at', 'requested_end_at']));
            if ($allowed === []) {
                throw ValidationException::withMessages(['content_request' => 'Tidak ada perubahan yang dikirim.']);
            }
            $old = $locked->only(array_keys($allowed));
            $locked->fill($allowed)->save();
            foreach ($locked->schedules()->whereIn('sync_status', [SyncStatus::Pending, SyncStatus::Synced, SyncStatus::Failed])->lockForUpdate()->get() as $schedule) {
                $wasSynced = $schedule->sync_status === SyncStatus::Synced;
                $schedule->sync_status = SyncStatus::Cancelled;
                $schedule->save();
                activity()->performedOn($schedule)->causedBy($actor)->withProperties(['previous_sync_status' => $wasSynced ? 'synced' : 'pending', 'sync_status' => 'cancelled'])->log('Schedule retracted for content change');
            }
            $updated = app(ContentWorkflowService::class)->transition($locked, ContentStatus::UnderReview, $actor, 'Perubahan konten diajukan untuk ditinjau');
            activity()->performedOn($updated)->causedBy($actor)->withProperties(['old_values' => $old, 'new_values' => $allowed])->log('Post-approval content change submitted');

            return $updated;
        });
    }
}
