<?php

namespace App\Events;

use App\Models\ContentRequest;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ContentStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public ContentRequest $request, public string $from, public string $to, public User $actor) {}

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('users.'.$this->request->user_id)];
        foreach (['approver', 'operator', 'admin'] as $role) {
            $channels[] = new PrivateChannel('roles.'.$role);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'content.status.changed';
    }

    public function broadcastWith(): array
    {
        return ['content_request_id' => $this->request->getKey(), 'from' => $this->from, 'to' => $this->to];
    }
}
