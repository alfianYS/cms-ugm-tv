<?php

namespace App\Contracts;

use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;

interface SignagePublisher
{
    public function healthCheck(): bool;

    /** @return array<int, array{display_id:string, display_group_id:?string, name:string, online:?bool, width:?int, height:?int}> */
    public function listDisplays(): array;

    /** @return array<int, array<string, mixed>> */
    public function listEvents(): array;

    /** @return array<int, Screen> */
    public function syncScreens(): array;

    public function uploadMedia(MediaAsset $asset): string;

    public function publish(Schedule $schedule): PublishResult;

    public function unpublish(Schedule $schedule): void;
}
