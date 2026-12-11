<?php

namespace App\Services;

use App\Contracts\SignagePublisher;
use App\Models\Screen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ScreenManagementService
{
    public function create(array $attributes, User $actor): Screen
    {
        $this->authorizeAdmin($actor);

        return DB::transaction(function () use ($attributes, $actor): Screen {
            $screen = Screen::query()->create($attributes);
            activity()->performedOn($screen)->causedBy($actor)->withProperties($attributes)->log('Screen created');

            return $screen;
        });
    }

    public function update(Screen $screen, array $attributes, User $actor): Screen
    {
        $this->authorizeAdmin($actor);

        return DB::transaction(function () use ($screen, $attributes, $actor): Screen {
            $locked = Screen::query()->lockForUpdate()->findOrFail($screen->getKey());
            $before = $locked->only(array_keys($attributes));
            $locked->fill($attributes)->save();
            activity()->performedOn($locked)->causedBy($actor)->withProperties(['old' => $before, 'new' => $locked->only(array_keys($attributes))])->log('Screen updated');

            return $locked->refresh();
        });
    }

    public function syncFromXibo(User $actor, SignagePublisher $publisher): array
    {
        $this->authorizeAdmin($actor);
        try {
            $screens = $publisher->syncScreens();
            activity()->causedBy($actor)->withProperties(['count' => count($screens)])->log('Screens synchronized from signage provider');

            return $screens;
        } catch (Throwable $exception) {
            activity()->causedBy($actor)->withProperties(['error' => $exception->getMessage()])->log('Screen synchronization failed');
            throw $exception;
        }
    }

    public function delete(Screen $screen, User $actor): void
    {
        $this->authorizeAdmin($actor);
        DB::transaction(function () use ($screen, $actor): void {
            $locked = Screen::query()->lockForUpdate()->findOrFail($screen->getKey());
            if ($locked->schedules()->whereIn('sync_status', ['pending', 'synced'])->exists()) {
                throw ValidationException::withMessages(['screen' => 'Layar dengan jadwal aktif tidak dapat dihapus.']);
            }
            $locked->delete();
            activity()->performedOn($locked)->causedBy($actor)->log('Screen deleted');
        });
    }

    private function authorizeAdmin(User $actor): void
    {
        if (! $actor->hasRole('admin')) {
            throw ValidationException::withMessages(['screen' => 'Hanya admin yang dapat mengelola data layar.']);
        }
    }
}
