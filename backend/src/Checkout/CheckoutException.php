<?php

declare(strict_types=1);

namespace App\Checkout;

/** A business-rule failure (out of stock, card declined...) that becomes a clean JSON error. */
final class CheckoutException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 409,
        private readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public function payload(): array
    {
        return ['error' => $this->getMessage(), 'code' => $this->errorCode] + $this->extra;
    }
}
