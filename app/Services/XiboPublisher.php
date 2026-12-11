<?php

namespace App\Services;

use App\Contracts\PublishResult;
use App\Contracts\SignagePublisher;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class XiboPublisher implements SignagePublisher
{
    public function __construct(private readonly XiboClient $client) {}

    public function healthCheck(): bool
    {
        try {
            $this->client->send('get', '/display');

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public function listDisplays(): array
    {
        return array_map(fn (array $display): array => [
            'display_id' => (string) $display['displayId'],
            'display_group_id' => isset($display['displayGroupId']) ? (string) $display['displayGroupId'] : null,
            'name' => (string) ($display['display'] ?? 'Display '.$display['displayId']),
            'online' => isset($display['loggedIn']) ? (bool) $display['loggedIn'] : null,
            'width' => isset($display['resolution']['width']) ? (int) $display['resolution']['width'] : null,
            'height' => isset($display['resolution']['height']) ? (int) $display['resolution']['height'] : null,
        ], $this->client->send('get', '/display'));
    }

    public function uploadMedia(MediaAsset $asset): string
    {
        if ($asset->xibo_media_id) {
            return $asset->xibo_media_id;
        }
        $response = $this->client->upload(
            Storage::disk('media')->path($asset->path),
            $asset->original_name,
            pathinfo($asset->original_name, PATHINFO_FILENAME),
        );
        $id = $response['mediaId'] ?? null;
        if (! $id) {
            throw new RuntimeException('Xibo media upload response did not contain mediaId.');
        }
        $asset->forceFill(['xibo_media_id' => (string) $id])->save();
        activity()->performedOn($asset)->withProperties(['xibo_media_id' => (string) $id])->log('Media uploaded to Xibo');

        return (string) $id;
    }

    public function publish(Schedule $schedule): PublishResult
    {
        $schedule->loadMissing(['contentRequest.mediaAssets', 'screen']);
        $asset = $schedule->contentRequest->mediaAssets->firstOrFail();
        $mediaId = $schedule->xibo_media_id ?: $this->uploadMedia($asset);
        $schedule->forceFill(['xibo_media_id' => $mediaId])->save();
        $screen = $schedule->screen;
        if (! $screen->xibo_display_group_id) {
            throw new RuntimeException('The screen must be assigned to an Xibo display group.');
        }

        if (! $schedule->xibo_layout_id) {
            $layout = $this->client->send('post', '/layout/fullscreen', array_filter([
                'id' => (int) $mediaId,
                'type' => 'media',
                'resolutionId' => $screen->xibo_resolution_id,
                'backgroundColor' => '#000000',
                'layoutDuration' => (bool) config('services.xibo.image_duration', 10),
            ], fn ($value) => $value !== null));
            $layoutId = $layout['layoutId'] ?? null;
            if (! $layoutId) {
                throw new RuntimeException('Xibo full-screen layout response did not contain layoutId.');
            }
            $schedule->forceFill(['xibo_layout_id' => (string) $layoutId])->save();
        }

        if (! $schedule->xibo_event_id) {
            $event = $this->client->send('post', '/schedule', [
                'eventTypeId' => 1,
                'campaignId' => (int) $schedule->xibo_layout_id,
                'displayOrder' => 1,
                'isPriority' => 0,
                'displayGroupIds' => [(int) $screen->xibo_display_group_id],
                'fromDt' => $schedule->start_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                'toDt' => $schedule->end_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                'dayPartId' => 0,
                'syncTimezone' => 0,
            ]);
            $eventId = $event['eventId'] ?? null;
            if (! $eventId) {
                throw new RuntimeException('Xibo schedule response did not contain eventId.');
            }
            $schedule->forceFill(['xibo_event_id' => (string) $eventId])->save();
        }
        activity()->performedOn($schedule)->withProperties([
            'xibo_media_id' => $mediaId, 'xibo_layout_id' => $schedule->xibo_layout_id,
            'xibo_event_id' => $schedule->xibo_event_id,
        ])->log('Schedule synchronized to Xibo');

        return new PublishResult((string) $schedule->xibo_layout_id, (string) $schedule->xibo_event_id);
    }

    public function unpublish(Schedule $schedule): void
    {
        if ($schedule->xibo_event_id) {
            $this->client->send('delete', '/schedule/'.urlencode($schedule->xibo_event_id));
        }
        if ($schedule->xibo_layout_id) {
            $this->client->send('delete', '/layout/'.urlencode($schedule->xibo_layout_id));
        }
        activity()->performedOn($schedule)->withProperties([
            'xibo_event_id' => $schedule->xibo_event_id, 'xibo_layout_id' => $schedule->xibo_layout_id,
            'media_retained' => true,
        ])->log('Schedule withdrawn from Xibo');
    }

    /** @return array<int, Screen> */
    public function syncScreens(): array
    {
        $displays = $this->client->send('get', '/display');
        $groups = $this->client->send('get', '/displaygroup');
        $groupIdsByDisplay = [];
        foreach ($groups as $group) {
            foreach ($group['displays'] ?? [] as $member) {
                $groupIdsByDisplay[(string) ($member['displayId'] ?? '')] = (string) $group['displayGroupId'];
            }
        }

        return array_map(function (array $display) use ($groupIdsByDisplay): Screen {
            $displayId = (string) $display['displayId'];
            $resolution = $display['resolution'] ?? [];
            $screen = Screen::query()->firstOrNew(['xibo_display_id' => $displayId]);
            $screen->fill([
                'name' => $display['display'] ?? 'Display '.$displayId,
                'xibo_display_group_id' => $groupIdsByDisplay[$displayId] ?? (isset($display['displayGroupId']) ? (string) $display['displayGroupId'] : null),
                'xibo_resolution_id' => $display['resolutionId'] ?? null,
                'resolution_width' => $resolution['width'] ?? null,
                'resolution_height' => $resolution['height'] ?? null,
                'orientation' => strtolower($display['orientation'] ?? 'landscape'),
                'is_active' => true,
                'last_synced_at' => now(),
            ])->save();
            activity()->performedOn($screen)->withProperties([
                'xibo_display_id' => $displayId, 'xibo_display_group_id' => $screen->xibo_display_group_id,
                'online' => $display['loggedIn'] ?? null,
            ])->log('Screen synchronized from Xibo');

            return $screen;
        }, $displays);
    }

    public function listEvents(): array
    {
        return $this->client->send('get', '/schedule');
    }
}
