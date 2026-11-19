<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when attempting to delete a Tier that is still bound to
 * active subscriptions or existing API keys.
 *
 * SRP: Exists solely to represent the domain constraint that a tier
 * in active use cannot be removed without first reassigning its dependents.
 */
class TierInUseException extends RuntimeException
{
    public function __construct(string $message = 'This tier is still in use and cannot be deleted.')
    {
        parent::__construct($message, 409);
    }
}

