<?php

namespace App\Services\AI\Tools;

use Illuminate\Contracts\Support\Arrayable;

/**
 * Normalized tool result (Phase 15).
 *
 * Every tool returns this exact envelope to the AI layer. Database exceptions
 * and secrets NEVER leak through it — internal failures collapse to a generic
 * 'tool_execution_failed' code with the details kept in the log only.
 *
 * Success:
 *   { "success": true,  "data": {...}, "message": "..." }
 * Failure:
 *   { "success": false, "error_code": "PRODUCT_NOT_FOUND", "message": "..." }
 */
class ToolResult implements Arrayable
{
    public const ERROR_CODE_DEFAULT = 'tool_execution_failed';

    public function __construct(
        public readonly bool $success,
        public readonly array $data = [],
        public readonly string $message = '',
        public readonly string $errorCode = self::ERROR_CODE_DEFAULT,
        public readonly ?string $approvalId = null
    ) {}

    public static function success(array $data = [], string $message = 'OK'): self
    {
        return new self(true, $data, $message, '');
    }

    public static function error(string $errorCode, string $message): self
    {
        return new self(false, [], $message, $errorCode);
    }

    public static function approvalRequired(string $message, ?string $approvalId = null): self
    {
        return new self(false, [], $message, 'approval_required', $approvalId);
    }

    public function toArray(): array
    {
        if ($this->success) {
            return [
                'success' => true,
                'data' => $this->data,
                'message' => $this->message,
            ];
        }

        $payload = [
            'success' => false,
            'error_code' => $this->errorCode,
            'message' => $this->message,
        ];

        if ($this->approvalId !== null) {
            $payload['approval_id'] = $this->approvalId;
        }

        return $payload;
    }
}
