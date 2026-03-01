<?php

namespace App\Events;

use App\Models\PrintJob;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PrintJobCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public PrintJob $printJob,
    ) {}

    public function broadcastOn(): Channel
    {
        return new PrivateChannel('agent.' . $this->printJob->print_agent_id);
    }

    public function broadcastWith(): array
    {
        $recipe = $this->printJob->recipe;

        return [
            'job' => [
                'id' => $this->printJob->id,
                'section' => $this->printJob->section,
                'recipe' => [
                    'id' => $recipe->id,
                    'title' => $recipe->title,
                    'source_url' => $recipe->source_url,
                    'shopping_list' => $recipe->shopping_list,
                    'mise_en_place' => $recipe->mise_en_place,
                    'cooking_steps' => $recipe->cooking_steps,
                ],
            ],
        ];
    }
}
