<?php

namespace App\Console\Commands;

use App\Contracts\SignagePublisher;
use App\Enums\SyncStatus;
use App\Models\Schedule;
use Illuminate\Console\Command;
use Throwable;

class XiboReconcile extends Command
{
    protected $signature = 'xibo:reconcile';

    protected $description = 'Report differences between local published schedules and Xibo.';

    public function handle(SignagePublisher $publisher): int
    {
        try {
            $remoteEvents = $publisher->listEvents();
        } catch (Throwable $exception) {
            $this->error('Xibo reconciliation failed: '.$exception->getMessage());
            activity()->withProperties(['error' => $exception->getMessage()])->log('Xibo reconciliation failed');

            return self::FAILURE;
        }

        $local = Schedule::query()->where('sync_status', SyncStatus::Synced)->get();
        $localIds = $local->pluck('xibo_event_id')->filter()->map(fn ($id) => (string) $id)->all();
        $remoteIds = collect($remoteEvents)->pluck('eventId')->filter()->map(fn ($id) => (string) $id)->all();
        $missing = array_values(array_diff($localIds, $remoteIds));
        $orphans = array_values(array_diff($remoteIds, $localIds));

        $this->table(['Difference', 'Xibo event IDs'], [
            ['Missing in Xibo', implode(', ', $missing) ?: 'None'],
            ['Orphaned in Xibo', implode(', ', $orphans) ?: 'None'],
        ]);
        activity()->withProperties(['missing' => $missing, 'orphaned' => $orphans])->log('Xibo reconciliation completed');

        return self::SUCCESS;
    }
}
