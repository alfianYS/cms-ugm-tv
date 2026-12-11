<?php

namespace App\Services;

use App\Contracts\PublishResult;
use App\Contracts\SignagePublisher;
use App\Models\MediaAsset;
use App\Models\Schedule;

class FakePublisher implements SignagePublisher
{
    public function healthCheck(): bool
    {
        return true;
    }

    public function listDisplays(): array
    {
        return config('signage.fake_displays', []);
    }

    public function listEvents(): array
    {
        return [];
    }

    public function syncScreens(): array
    {
        return [];
    }

    public function uploadMedia(MediaAsset $asset): string
    {
        $id = $asset->xibo_media_id ?: 'fake-media-'.$asset->getKey();
        $asset->forceFill(['xibo_media_id' => $id])->save();

        return $id;
    }

    public function publish(Schedule $schedule): PublishResult
    {
        if (config('signage.fake_should_fail')) {
            throw new \RuntimeException('Simulated signage publication failure.');
        }
        $layoutId = $schedule->xibo_layout_id ?: 'fake-layout-'.$schedule->getKey();
        $eventId = $schedule->xibo_event_id ?: 'fake-event-'.$schedule->getKey();
        $schedule->forceFill(['xibo_layout_id' => $layoutId, 'xibo_event_id' => $eventId])->save();
        activity()->performedOn($schedule)->withProperties([
            'layout_id' => $layoutId, 'event_id' => $eventId, 'playback_validated' => false,
        ])->log('Fake publication completed; playback was not validated.');

        return new PublishResult($layoutId, $eventId);
    }

    public function unpublish(Schedule $schedule): void
    {
        if (config('signage.fake_unpublish_should_fail')) {
            throw new \RuntimeException('Simulated signage withdrawal failure.');
        }
        activity()->performedOn($schedule)->withProperties([
            'layout_id' => $schedule->xibo_layout_id, 'event_id' => $schedule->xibo_event_id,
            'playback_validated' => false,
        ])->log('Fake publication withdrawn; playback was not validated.');
    }
}
