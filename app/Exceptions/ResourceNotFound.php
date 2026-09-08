<?php

namespace App\Exceptions;

/**
 * A named thing does not exist - an unknown currency code, an organization
 * slug nobody owns.
 *
 * Separate from Laravel's ModelNotFoundException so the message can name what
 * was actually asked for. "Unknown currency [XYZ]." tells an integrator what
 * to fix; a bare 404 does not.
 */
class ResourceNotFound extends DomainException
{
    public function __construct(string $errorCode, string $message)
    {
        parent::__construct($errorCode, $message, status: 404);
    }
}
