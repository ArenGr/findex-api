<?php

namespace App\Domain\Insurance\Services;

use RuntimeException;

/**
 * The upstream refused the identifiers somebody typed.
 *
 * Distinct from a failure: a mistyped plate, an ID that does not match the
 * vehicle's owner, a bank code nobody recognises. The message is the
 * upstream's own, in the visitor's own language - it is more specific than
 * anything that could be written here, and it could be about any of several
 * fields.
 */
class QuoteInputRejected extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $upstreamCode = null)
    {
        parent::__construct($message);
    }
}
