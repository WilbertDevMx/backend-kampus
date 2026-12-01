<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Quien compartió su ubicación la eliminó del chat (T-32): la app de la otra persona la quita de la
 * conversación sin recargar.
 */
class MessageDeleted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $matchId, public int $messageId) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.'.$this->matchId)];
    }

    public function broadcastAs(): string
    {
        return 'message.deleted';
    }

    /**
     * @return array{message: array{id: int, match_id: int}}
     */
    public function broadcastWith(): array
    {
        return [
            'message' => ['id' => $this->messageId, 'match_id' => $this->matchId],
        ];
    }
}
