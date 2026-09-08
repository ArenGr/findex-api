<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A rule of the business said no.
 *
 * Distinct from a validation failure (the input was well-formed) and from a
 * server error (nothing broke). "This travel request has expired" is the
 * shape: the caller did nothing wrong, the answer is still no.
 *
 * Every one of these carries a stable machine-readable code alongside the
 * human sentence. A mobile app or a Telegram bot cannot branch on a message
 * that is about to be translated into Armenian, and it should not have to
 * pattern-match on prose to know whether to offer a retry.
 */
class DomainException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        /** @var array<string, mixed> */
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'context' => $this->context ?: null,
        ], fn ($value) => $value !== null), $this->status);
    }
}
