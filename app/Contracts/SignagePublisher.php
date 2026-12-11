<?php

namespace App\Contracts;

use App\Models\Schedule;

interface SignagePublisher
{
    public function healthCheck(): bool;

    /** @return array<int, array{display_id:string, display_group_id:?string, name:string, online:?bool, width:?int, height:?int}> */
    public function listDisplays(): array;

    public function publish(Schedule $schedule): PublishResult;

    public function unpublish(Schedule $schedule): void;
}
