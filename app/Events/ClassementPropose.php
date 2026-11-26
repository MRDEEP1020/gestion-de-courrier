<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Prévient la fiche ouverte qu'une proposition de classement est arrivée.
class ClassementPropose implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public int $courrierId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("courrier.{$this->courrierId}");
    }

    public function broadcastAs(): string
    {
        return 'classement.propose';
    }
}
