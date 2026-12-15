<?php

namespace App\Exceptions;

use RuntimeException;

class FcmRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly bool $retryable = false,
        public readonly bool $invalidToken = false,
        public readonly int $httpStatus = 0,
    ) {
        parent::__construct($message);
    }
}
