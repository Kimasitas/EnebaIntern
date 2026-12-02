<?php

declare(strict_types=1);

namespace App\Checkout;

/**
 * Simulated payment provider - no real money moves. It follows the usual "test card" convention:
 * a few magic card numbers give a fixed result. The card number is only inspected here;
 * it is never stored or logged anywhere.
 */
final class PaymentGateway
{
    /** @return array{ok: bool, reason?: string} */
    public static function charge(int $amountCents, string $cardNumber): array
    {
        $digits = preg_replace('/\D+/', '', $cardNumber);

        return match ($digits) {
            '4242424242424242' => ['ok' => true],
            '4000000000000002' => ['ok' => false, 'reason' => 'Your card was declined'],
            '4000000000009995' => ['ok' => false, 'reason' => 'Insufficient funds'],
            default            => ['ok' => false, 'reason' => 'Unknown card. Use the test card 4242 4242 4242 4242'],
        };
    }
}
