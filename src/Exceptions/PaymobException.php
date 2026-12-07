<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/** Paymob answered, and the answer was not usable. */
final class PaymobException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly array $payload = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }

    public static function fromResponse(Response $response): self
    {
        $payload = (array) ($response->json() ?? []);

        return new self(
            'Paymob returned HTTP '.$response->status().'.',
            $response->status(),
            $payload,
        );
    }

    public static function unexpected(string $message, array $payload = []): self
    {
        return new self($message, null, $payload);
    }
}
