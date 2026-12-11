<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Jobs\PublishScheduleJob;
use App\Jobs\UnpublishScheduleJob;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    public function create(ContentRequest $request, Screen $screen, Carbon $startAt, Carbon $endAt, User $actor): Schedule
    {
        return DB::transaction(function () use ($request, $screen, $startAt, $endAt, $actor): Schedule {
            $lockedRequest = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $lockedScreen = Screen::query()->lockForUpdate()->findOrFail($screen->getKey());
            $this->authorizeOperator($actor);
            $this->validateSchedule($lockedRequest, $lockedScreen, $startAt, $endAt);
            $schedule = $lockedRequest->schedules()->create([
                'screen_id' => $lockedScreen->getKey(), 'start_at' => $startAt, 'end_at' => $endAt,
                'created_by' => $actor->getKey(), 'sync_status' => SyncStatus::Pending, 'sync_attempts' => 0,
            ]);
            app(ContentWorkflowService::class)->transition($lockedRequest, ContentStatus::Scheduled, $actor);
            activity()->performedOn($schedule)->causedBy($actor)->withProperties([
                'content_request_id' => $lockedRequest->getKey(), 'screen_id' => $lockedScreen->getKey(),
                'start_at' => $startAt->toIso8601String(), 'end_at' => $endAt->toIso8601String(),
            ])->log('Schedule created');

            return $schedule->refresh();
        });
    }

    public function publish(Schedule $schedule, User $actor): void
    {
        $this->authorizeOperator($actor);
        $locked = Schedule::query()->findOrFail($schedule->getKey());
        if (! in_array($locked->sync_status, [SyncStatus::Pending, SyncStatus::Failed], true)) {
            throw ValidationException::withMessages(['schedule' => 'Jadwal tidak dapat diterbitkan dalam status ini.']);
        }
        activity()->performedOn($locked)->causedBy($actor)->withProperties(['sync_status' => $locked->sync_status->value])->log('Schedule publication queued');
        PublishScheduleJob::dispatch($locked->getKey());
    }

    public function retry(Schedule $schedule, User $actor): void
    {
        $this->authorizeOperator($actor);
        $locked = Schedule::query()->findOrFail($schedule->getKey());
        if ($locked->sync_status !== SyncStatus::Failed) {
            throw ValidationException::withMessages(['schedule' => 'Hanya publikasi gagal yang dapat dicoba ulang.']);
        }
        activity()->performedOn($locked)->causedBy($actor)->log('Schedule publication retry queued');
        PublishScheduleJob::dispatch($locked->getKey());
    }

    public function update(Schedule $schedule, Screen $screen, Carbon $startAt, Carbon $endAt, User $actor): Schedule
    {
        return DB::transaction(function () use ($schedule, $screen, $startAt, $endAt, $actor): Schedule {
            $locked = Schedule::query()->lockForUpdate()->findOrFail($schedule->getKey());
            $lockedScreen = Screen::query()->lockForUpdate()->findOrFail($screen->getKey());
            $this->authorizeOperator($actor);
            if ($locked->sync_status !== SyncStatus::Pending) {
                throw ValidationException::withMessages(['schedule' => 'Jadwal yang sudah diproses tidak dapat diubah.']);
            }
            $this->validateSchedule($locked->contentRequest, $lockedScreen, $startAt, $endAt, $locked);
            $locked->screen()->associate($lockedScreen);
            $locked->start_at = $startAt;
            $locked->end_at = $endAt;
            $locked->save();
            activity()->performedOn($locked)->causedBy($actor)->log('Schedule updated');

            return $locked->refresh();
        });
    }

    public function cancel(Schedule $schedule, User $actor): Schedule
    {
        return DB::transaction(function () use ($schedule, $actor): Schedule {
            $locked = Schedule::query()->lockForUpdate()->findOrFail($schedule->getKey());
            $request = ContentRequest::query()->lockForUpdate()->findOrFail($locked->content_request_id);
            $this->authorizeOperator($actor);
            if (! in_array($locked->sync_status, [SyncStatus::Pending, SyncStatus::Synced, SyncStatus::Failed], true)) {
                throw ValidationException::withMessages(['schedule' => 'Jadwal ini tidak dapat dibatalkan.']);
            }
            $wasPublished = $locked->sync_status === SyncStatus::Synced;
            if (in_array($request->status, [ContentStatus::Scheduled, ContentStatus::Published], true)) {
                app(ContentWorkflowService::class)->transition($request, ContentStatus::Approved, $actor);
            }
            $locked->sync_status = SyncStatus::Cancelled;
            $locked->save();
            activity()->performedOn($locked)->causedBy($actor)->withProperties([
                'previous_sync_status' => $wasPublished ? SyncStatus::Synced->value : SyncStatus::Pending->value,
                'sync_status' => SyncStatus::Cancelled->value, 'content_request_id' => $request->getKey(),
            ])->log('Schedule cancelled');
            if ($wasPublished) {
                UnpublishScheduleJob::dispatch($locked->getKey());
            }

            return $locked->refresh();
        });
    }

    private function authorizeOperator(User $actor): void
    {
        if (! $actor->hasRole('operator')) {
            throw ValidationException::withMessages(['operator' => 'Hanya operator yang dapat mengelola jadwal.']);
        }
    }

    private function validateSchedule(ContentRequest $request, Screen $screen, Carbon $startAt, Carbon $endAt, ?Schedule $ignore = null): void
    {
        $allowedStatuses = [ContentStatus::Approved, ContentStatus::Expired];
        if ($ignore !== null) {
            $allowedStatuses[] = ContentStatus::Scheduled;
        }
        if (! in_array($request->status, $allowedStatuses, true)) {
            throw ValidationException::withMessages(['content_request' => 'Konten harus berstatus approved atau expired.']);
        }
        if (! $screen->is_active) {
            throw ValidationException::withMessages(['screen' => 'Layar tidak aktif.']);
        }
        $normalizedStart = $startAt->copy()->startOfSecond();
        $normalizedEnd = $endAt->copy()->startOfSecond();
        if ($normalizedStart->isPast() || ! $normalizedEnd->greaterThan($normalizedStart)) {
            throw ValidationException::withMessages(['start_at' => 'Waktu mulai tidak boleh di masa lalu dan waktu selesai harus setelah waktu mulai.']);
        }
        $activeSchedule = $request->schedules()->whereIn('sync_status', [SyncStatus::Pending, SyncStatus::Synced])
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))->exists();
        if ($activeSchedule) {
            throw ValidationException::withMessages(['schedule' => 'Permintaan ini sudah memiliki jadwal aktif.']);
        }
    }
}
