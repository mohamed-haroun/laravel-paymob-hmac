<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac;

/**
 * Verifies the HMAC of a Paymob Accept "Transaction Processed" callback (POST).
 *
 * The signed string is the 20 documented fields of `obj`, in the documented
 * order, cast to strings and joined with no separator. The signature is
 * HMAC-SHA512 with your HMAC secret, lowercase hex.
 *
 * @see https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback
 */
final class PaymobHmac
{
    /** Dot paths into `obj`, in the order Paymob signs them. */
    public const FIELDS = [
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

    public function __construct(private readonly string $secret)
    {
    }

    /** Build the string Paymob signs, from the `obj` array of the callback. */
    public function concatenate(array $obj): string
    {
        $out = '';

        foreach (self::FIELDS as $path) {
            $out .= $this->stringify($this->get($obj, $path));
        }

        return $out;
    }

    /** Compute the expected lowercase hex signature. */
    public function sign(array $obj): string
    {
        return hash_hmac('sha512', $this->concatenate($obj), $this->secret);
    }

    /** Constant-time check. A missing or empty signature is a mismatch. */
    public function verify(array $obj, ?string $received): bool
    {
        if ($this->secret === '' || $received === null || $received === '') {
            return false;
        }

        return hash_equals($this->sign($obj), strtolower(trim($received)));
    }

    private function get(array $data, string $path): mixed
    {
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
            default => (string) $value,
        };
    }
}
