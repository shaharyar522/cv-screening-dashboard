<?php

namespace App\Exceptions;

use RuntimeException;

/** A problem with one CV whose message is safe and clear enough to show to HR. */
class CvProblem extends RuntimeException
{
    public function __construct(string $message, public readonly string $status = 'failed')
    {
        parent::__construct($message);
    }

    public static function review(string $message): self
    {
        return new self($message, 'needs_review');
    }
}
