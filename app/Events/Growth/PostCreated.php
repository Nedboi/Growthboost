<?php

namespace App\Events\Growth;

use App\Models\Growth\GrowthPost;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PostCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPost $post,
        public readonly User $author
    ) {}
}
