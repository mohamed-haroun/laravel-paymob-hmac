<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac;

use Illuminate\Http\Request;

/**
 * A Paymob callback that has been checked against your HMAC secret.
 *
 * The middleware puts one of these on the request as the `paymob_callback`
 * attribute, so your controller can read the order id, the token or the
 * subscription id without touching the raw payload.
 */
final class Callback
{
    public function __construct(
        public readonly CallbackType $type,
        public readonly array $payload,
        public readonly array $query,
        public readonly bool $verified,
    ) {
    }

    public static function fromRequest(Request $request, PaymobHmac $verifier, string $signatureParameter = 'hmac'): self
    {
        $payload = $request->isJson() ? (array) $request->json()->all() : (array) $request->request->all();
        $query = $request->query->all();
        $type = $verifier->detectType($payload, $query) ?? CallbackType::Transaction;
        $signature = $request->query($signatureParameter);

        if (! is_string($signature) && isset($payload[$signatureParameter]) && is_string($payload[$signatureParameter])) {
            $signature = $payload[$signatureParameter];
        }

        return new self(
            $type,
            $payload,
            $query,
            $verifier->verifyCallback($type, $payload, $query, is_string($signature) ? $signature : null),
        );
    }

    /** The signed body of the callback: `obj` for transactions and tokens, the query for a response. */
    public function data(): array
    {
        if ($this->type === CallbackType::TransactionResponse) {
            return $this->query;
        }

        $obj = $this->payload['obj'] ?? null;

        return is_array($obj) ? $obj : $this->payload;
    }

    public function transactionId(): ?int
    {
        return $this->int($this->data(), 'id');
    }

    public function orderId(): ?int
    {
        return $this->int($this->data(), 'order.id') ?? $this->int($this->data(), 'order_id');
    }

    public function success(): ?bool
    {
        $value = $this->data()['success'] ?? null;

        return $value === null ? null : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function cardToken(): ?string
    {
        $token = $this->data()['token'] ?? null;

        return is_string($token) ? $token : null;
    }

    public function subscriptionId(): ?int
    {
        return $this->int($this->payload, 'subscription_data.id');
    }

    public function triggerType(): ?string
    {
        $trigger = $this->payload['trigger_type'] ?? null;

        return is_string($trigger) ? $trigger : null;
    }

    private function int(array $data, string $path): ?int
    {
        if (array_key_exists($path, $data)) {
            return is_numeric($data[$path]) ? (int) $data[$path] : null;
        }

        $value = $data;

        foreach (explode('.', $path) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
