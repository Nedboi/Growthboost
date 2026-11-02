<?php

namespace App\Contracts\AI;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;

/**
 * Type contract for AI tool handlers (Milestone 3, gap A3).
 *
 * A tool handler is a class that implements this interface and returns the
 * normalized ToolResult envelope. The registry accepts either an instance of
 * this interface or a legacy closure `fn(ToolContext, array): ToolResult`;
 * in both cases the ToolResult return type is enforced at execution time —
 * a handler that returns anything else is treated as a tool failure, never
 * passed through to the model.
 */
interface AIToolInterface
{
    public function handle(ToolContext $context, array $input): ToolResult;
}