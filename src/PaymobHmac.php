<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac;

/**
 * Verifies the HMAC-SHA512 signature Paymob sends with each of its four callbacks.
 *
 * Every callback signs a different string:
 *
 * - Transaction Processed (POST): 20 fields of `obj`, in Paymob's order.
 * - Transaction Response (GET):   the same 20 fields as query parameters, but the
 *                                 transaction id and order id are `id` and `order_id`.
 * - Card Token (POST):            8 fields of `obj`.
 * - Subscription (POST):          `{trigger_type}for{subscription_data.id}`.
 *
 * Booleans are signed as `true` / `false`, and a null value as an empty string.
 * The signature is HMAC-SHA512 with your HMAC secret, lowercase hex.
 *
 * @see https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback
 * @see https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-for-card-tokens
 * @see https://developers.paymob.com/paymob-docs/developers/subscription/hmac-calculation-for-subscription-callback
 */
final class PaymobHmac
{
    /** Dot paths into `obj` for a Transaction Processed callback, in the order Paymob signs them. */
    public const TRANSACTION_FIELDS = [
        'amount_cents',
        'created_at',
        'currency',
        'error_occured',
        'has_parent_transaction',
        'id',
        'integration_id',
        'is_3d_secure',
        'is_auth',
        'is_capture',
        'is_refunded',
        'is_standalone_payment',
        'is_voided',
        'order.id',
        'owner',
        'pending',
        'source_data.pan',
        'source_data.sub_type',
        'source_data.type',
        'success',
    ];

    /** Paths into the query parameters of a Transaction Response (GET) callback. */
    public const RESPONSE_FIELDS = [
        'amount_cents',
        'created_at',
        'currency',
        'error_occured',
        'has_parent_transaction',
        'id',
        'integration_id',
        'is_3d_secure',
        'is_auth',
        'is_capture',
        'is_refunded',
        'is_standalone_payment',
        'is_voided',
        'order_id',
        'owner',
        'pending',
        'source_data.pan',
        'source_data.sub_type',
        'source_data.type',
        'success',
    ];

    /** Paths into `obj` for a Card Token callback. */
    public const CARD_TOKEN_FIELDS = [
        'card_subtype',
        'created_at',
        'email',
        'id',
        'masked_pan',
        'merchant_id',
        'order_id',
        'token',
    ];

    /** @deprecated Use TRANSACTION_FIELDS. Kept so v1 callers keep working. */
    public const FIELDS = self::TRANSACTION_FIELDS;

    public function __construct(private readonly string $secret)
    {
    }

    public function secretIsSet(): bool
    {
        return $this->secret !== '';
    }

    /** Build the string a Transaction Processed callback signs, from its `obj` array. */
    public function concatenate(array $data, array $fields = self::TRANSACTION_FIELDS): string
    {
        $out = '';

        foreach ($fields as $path) {
            $out .= $this->stringify($this->get($data, $path));
        }

        return $out;
    }

    /** Compute the expected lowercase hex signature for the given payload and field list. */
    public function sign(array $data, array $fields = self::TRANSACTION_FIELDS): string
    {
        return hash_hmac('sha512', $this->concatenate($data, $fields), $this->secret);
    }

    /** Constant-time check. A missing or empty signature is a mismatch. */
    public function verify(array $data, ?string $received, array $fields = self::TRANSACTION_FIELDS): bool
    {
        if (! $this->secretIsSet() || $received === null || trim($received) === '') {
            return false;
        }

        return hash_equals($this->sign($data, $fields), strtolower(trim($received)));
    }

    /** The string a Subscription callback signs: `{trigger_type}for{subscription_data.id}`. */
    public function concatenateSubscription(array $payload): string
    {
        $triggerType = (string) $this->get($payload, 'trigger_type');
        $id = $this->stringify($this->get($payload, 'subscription_data.id'));

        return $triggerType.'for'.$id;
    }

    /** Verify a Subscription callback. Its signature travels in the body, not the query. */
    public function verifySubscription(array $payload): bool
    {
        $received = $payload['hmac'] ?? null;

        if (! $this->secretIsSet() || ! is_string($received) || trim($received) === '') {
            return false;
        }

        $expected = hash_hmac('sha512', $this->concatenateSubscription($payload), $this->secret);

        return hash_equals($expected, strtolower(trim($received)));
    }

    /**
     * Verify a callback of a known type.
     *
     * For the three callbacks that carry the signature in the query string,
     * `$signature` wins when given and otherwise falls back to `$query['hmac']`.
     * The Subscription callback always reads its own `hmac` from the body.
     */
    public function verifyCallback(CallbackType $type, array $payload, array $query = [], ?string $signature = null): bool
    {
        $signature ??= isset($query['hmac']) && is_string($query['hmac']) ? $query['hmac'] : null;

        return match ($type) {
            CallbackType::Transaction => $this->verify($this->object($payload), $signature, self::TRANSACTION_FIELDS),
            CallbackType::CardToken => $this->verify($this->object($payload), $signature, self::CARD_TOKEN_FIELDS),
            CallbackType::TransactionResponse => $this->verify($query, $signature, self::RESPONSE_FIELDS),
            CallbackType::Subscription => $this->verifySubscription($payload),
        };
    }

    /** Work out which callback this is from the shape of the request. */
    public function detectType(array $payload, array $query = []): ?CallbackType
    {
        if (isset($payload['subscription_data']) && is_array($payload['subscription_data'])) {
            return CallbackType::Subscription;
        }

        if (isset($payload['obj']) && is_array($payload['obj'])) {
            $type = strtoupper((string) ($payload['type'] ?? ''));

            return $type === 'TOKEN' ? CallbackType::CardToken : CallbackType::Transaction;
        }

        return $query === [] ? null : CallbackType::TransactionResponse;
    }

    private function object(array $payload): array
    {
        $obj = $payload['obj'] ?? null;

        return is_array($obj) ? $obj : $payload;
    }

    private function get(array $data, string $path): mixed
    {
        // A GET response sends flat query keys such as `source_data.pan`, so a
        // literal key wins over walking the dots. PHP rewrites dots to
        // underscores in query parameters, so that spelling is accepted too.
        if (array_key_exists($path, $data)) {
            return $data[$path];
        }

        $normalised = str_replace('.', '_', $path);

        if ($normalised !== $path && array_key_exists($normalised, $data)) {
            return $data[$normalised];
        }

        $value = $data;

        foreach (explode('.', $path) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => '',
            is_array($value) => '',
            default => (string) $value,
        };
    }
}
