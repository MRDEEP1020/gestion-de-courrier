<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Prévient l'agent, sur son canal privé, que l'OCR d'un de ses brouillons est terminé.
class BrouillonOcrTermine implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $brouillonId,
        public int $creeParId,
        public string $statut,
        public ?int $confiance = null,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("App.Models.User.{$this->creeParId}");
    }

    public function broadcastAs(): string
    {
        return 'brouillon.ocr.termine';
    }
}
