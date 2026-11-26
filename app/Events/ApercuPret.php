<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Prévient la visionneuse que les pages de l'aperçu sécurisé sont prêtes.
class ApercuPret implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $type,
        public int $id,
        public string $canal,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->canal);
    }

    public function broadcastAs(): string
    {
        return 'apercu.pret';
    }

    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'id' => $this->id];
    }
}
