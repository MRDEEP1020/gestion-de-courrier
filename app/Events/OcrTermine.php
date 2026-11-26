<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Prévient en direct, sur le canal du courrier, que l'OCR est terminé.
class OcrTermine implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $courrierId,
        public string $statut,
        public ?int $confiance = null,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("courrier.{$this->courrierId}");
    }

    public function broadcastAs(): string
    {
        return 'ocr.termine';
    }
}
