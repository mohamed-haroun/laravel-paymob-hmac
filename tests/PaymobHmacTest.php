<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Tests;

use MohamedHaroun\PaymobHmac\CallbackType;
use MohamedHaroun\PaymobHmac\PaymobHmac;
use PHPUnit\Framework\TestCase;

final class PaymobHmacTest extends TestCase
{
    // Sample transaction from the Paymob docs (HMAC Transaction Callback, updated 2026-06-01).
    private const OBJ = [
        'amount_cents' => 100,
        'created_at' => '2020-03-25T18:39:44.719228',
        'currency' => 'EGP',
        'error_occured' => false,
        'has_parent_transaction' => false,
        'id' => 2556706,
        'integration_id' => 6741,
        'is_3d_secure' => true,
        'is_auth' => false,
        'is_capture' => false,
        'is_refunded' => false,
        'is_standalone_payment' => true,
        'is_voided' => false,
        'order' => ['id' => 4778239],
        'owner' => 4705,
        'pending' => false,
        'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
        'success' => true,
    ];

    private const EXPECTED_STRING = '1002020-03-25T18:39:44.719228EGPfalsefalse25567066741truefalsefalsefalsetruefalse47782394705false2346MasterCardcardtrue';

    // HMAC-SHA512 of EXPECTED_STRING with the secret "test-secret".
    private const EXPECTED_HMAC = '4f58b70d04ded9bfadede536d18348e3d68053c3c8e3a0be42e9189798bdfdd65173856e99902d78dd777d5e12d306f80351a4f0263d431f8d258ce6ee6eee56';

    // The 2024 sample Paymob publishes on the HMAC Transaction Callback page.
    private const DOCS_TRANSACTION_OBJ = [
        'id' => 192036465,
        'pending' => false,
        'amount_cents' => 100000,
        'success' => true,
        'is_auth' => false,
        'is_capture' => false,
        'is_standalone_payment' => true,
        'is_voided' => false,
        'is_refunded' => false,
        'is_3d_secure' => true,
        'integration_id' => 4097558,
        'profile_id' => 164295,
        'has_parent_transaction' => false,
        'order' => ['id' => 217503754, 'amount_cents' => 100000],
        'created_at' => '2024-06-13T11:33:44.592345',
        'currency' => 'EGP',
        'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
        'owner' => 4302852,
        'error_occured' => false,
    ];

    private const DOCS_TRANSACTION_STRING = '1000002024-06-13T11:33:44.592345EGPfalsefalse1920364654097558truefalsefalsefalsetruefalse2175037544302852false2346MasterCardcardtrue';

    // The 2026 sample Paymob publishes on the HMAC Card Token Callback page.
    private const DOCS_TOKEN_OBJ = [
        'id' => 17233884,
        'token' => '0c045bd5330aa3d666d72830d4bcf0e60e10902df9fb2340af978bbf',
        'masked_pan' => 'xxxx-xxxx-xxxx-2346',
        'merchant_id' => 164295,
        'card_subtype' => 'MasterCard',
        'created_at' => '2026-11-16T10:44:52.523591',
        'email' => 'example.test@example.com',
        'order_id' => '655608785',
    ];

    private const DOCS_TOKEN_STRING = 'MasterCard2026-11-16T10:44:52.523591example.test@example.com17233884xxxx-xxxx-xxxx-23461642956556087850c045bd5330aa3d666d72830d4bcf0e60e10902df9fb2340af978bbf';

    public function test_it_builds_the_documented_transaction_string(): void
    {
        $this->assertSame(self::EXPECTED_STRING, (new PaymobHmac('test-secret'))->concatenate(self::OBJ));
    }

    public function test_it_reproduces_the_published_transaction_sample(): void
    {
        $this->assertSame(self::DOCS_TRANSACTION_STRING, (new PaymobHmac('secret'))->concatenate(self::DOCS_TRANSACTION_OBJ));
    }

    public function test_it_reproduces_the_published_card_token_sample(): void
    {
        $hmac = new PaymobHmac('secret');

        $this->assertSame(self::DOCS_TOKEN_STRING, $hmac->concatenate(self::DOCS_TOKEN_OBJ, PaymobHmac::CARD_TOKEN_FIELDS));
    }

    public function test_the_transaction_field_order_is_the_documented_one(): void
    {
        $this->assertSame([
            'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
            'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
            'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
            'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
        ], PaymobHmac::TRANSACTION_FIELDS);

        // The GET response callback signs `id` and `order_id` in the same two slots.
        $this->assertSame('order_id', PaymobHmac::RESPONSE_FIELDS[13]);
        $this->assertSame('id', PaymobHmac::RESPONSE_FIELDS[5]);
    }

    public function test_it_signs_and_verifies(): void
    {
        $v = new PaymobHmac('test-secret');

        $this->assertSame(self::EXPECTED_HMAC, $v->sign(self::OBJ));
        $this->assertTrue($v->verify(self::OBJ, self::EXPECTED_HMAC));
        $this->assertTrue($v->verify(self::OBJ, strtoupper(self::EXPECTED_HMAC)));
        $this->assertTrue($v->verify(self::OBJ, ' '.self::EXPECTED_HMAC.' '));
    }

    public function test_it_rejects_tampered_data(): void
    {
        $obj = self::OBJ;
        $obj['amount_cents'] = 1;

        $this->assertFalse((new PaymobHmac('test-secret'))->verify($obj, self::EXPECTED_HMAC));
    }

    public function test_it_rejects_wrong_secret_and_missing_signature(): void
    {
        $this->assertFalse((new PaymobHmac('other'))->verify(self::OBJ, self::EXPECTED_HMAC));
        $this->assertFalse((new PaymobHmac('test-secret'))->verify(self::OBJ, null));
        $this->assertFalse((new PaymobHmac('test-secret'))->verify(self::OBJ, ''));
        $this->assertFalse((new PaymobHmac('test-secret'))->verify(self::OBJ, '   '));
        $this->assertFalse((new PaymobHmac(''))->verify(self::OBJ, self::EXPECTED_HMAC));
    }

    public function test_a_missing_field_is_signed_as_an_empty_string(): void
    {
        $obj = self::OBJ;
        unset($obj['owner'], $obj['source_data']['pan']);

        $v = new PaymobHmac('test-secret');

        $this->assertStringStartsWith('1002020-03-25T18:39:44.719228EGPfalsefalse25567066741truefalsefalsefalsetruefalse4778239false', $v->concatenate($obj));
        $this->assertTrue($v->verify($obj, $v->sign($obj)));
    }

    public function test_it_verifies_a_transaction_response_callback(): void
    {
        $query = [
            'amount_cents' => '100000',
            'created_at' => '2024-06-13T11:33:44.592345',
            'currency' => 'EGP',
            'error_occured' => 'false',
            'has_parent_transaction' => 'false',
            'id' => '192036465',
            'integration_id' => '4097558',
            'is_3d_secure' => 'true',
            'is_auth' => 'false',
            'is_capture' => 'false',
            'is_refunded' => 'false',
            'is_standalone_payment' => 'true',
            'is_voided' => 'false',
            'order_id' => '217503754',
            'owner' => '4302852',
            'pending' => 'false',
            'source_data.pan' => '2346',
            'source_data.sub_type' => 'MasterCard',
            'source_data.type' => 'card',
            'success' => 'true',
        ];

        $v = new PaymobHmac('secret');
        $signature = $v->sign($query, PaymobHmac::RESPONSE_FIELDS);

        $this->assertSame(
            '1000002024-06-13T11:33:44.592345EGPfalsefalse1920364654097558truefalsefalsefalsetruefalse2175037544302852false2346MasterCardcardtrue',
            $v->concatenate($query, PaymobHmac::RESPONSE_FIELDS)
        );
        $this->assertTrue($v->verifyCallback(CallbackType::TransactionResponse, [], $query, $signature));
        $this->assertFalse($v->verifyCallback(CallbackType::TransactionResponse, [], ['order_id' => '1'] + $query, $signature));
    }

    public function test_it_verifies_a_response_whose_dotted_keys_php_rewrote_to_underscores(): void
    {
        $query = [
            'amount_cents' => '100000',
            'created_at' => '2024-06-13T11:33:44.592345',
            'currency' => 'EGP',
            'error_occured' => 'false',
            'has_parent_transaction' => 'false',
            'id' => '192036465',
            'integration_id' => '4097558',
            'is_3d_secure' => 'true',
            'is_auth' => 'false',
            'is_capture' => 'false',
            'is_refunded' => 'false',
            'is_standalone_payment' => 'true',
            'is_voided' => 'false',
            'order_id' => '217503754',
            'owner' => '4302852',
            'pending' => 'false',
            'source_data_pan' => '2346',
            'source_data_sub_type' => 'MasterCard',
            'source_data_type' => 'card',
            'success' => 'true',
        ];

        $v = new PaymobHmac('secret');
        $signature = $v->sign($query, PaymobHmac::RESPONSE_FIELDS);

        $this->assertSame(
            '1000002024-06-13T11:33:44.592345EGPfalsefalse1920364654097558truefalsefalsefalsetruefalse2175037544302852false2346MasterCardcardtrue',
            $v->concatenate($query, PaymobHmac::RESPONSE_FIELDS)
        );
        $this->assertTrue($v->verifyCallback(CallbackType::TransactionResponse, [], $query, $signature));
    }

    public function test_it_verifies_a_subscription_callback(): void
    {
        $payload = [
            'paymob_request_id' => 'df9e4ecf-12e0-4925-b258-65423f32bc98',
            'subscription_data' => ['id' => 1264, 'state' => 'suspended', 'amount_cents' => 330],
            'trigger_type' => 'suspended',
        ];

        $v = new PaymobHmac('secret');

        $this->assertSame('suspendedfor1264', $v->concatenateSubscription($payload));

        $payload['hmac'] = hash_hmac('sha512', 'suspendedfor1264', 'secret');

        $this->assertTrue($v->verifySubscription($payload));
        $this->assertTrue($v->verifyCallback(CallbackType::Subscription, $payload));

        $payload['trigger_type'] = 'canceled';

        $this->assertFalse($v->verifySubscription($payload));
    }

    public function test_it_detects_the_callback_type(): void
    {
        $v = new PaymobHmac('secret');

        $this->assertSame(CallbackType::Transaction, $v->detectType(['type' => 'TRANSACTION', 'obj' => self::OBJ]));
        $this->assertSame(CallbackType::CardToken, $v->detectType(['type' => 'TOKEN', 'obj' => self::DOCS_TOKEN_OBJ]));
        $this->assertSame(CallbackType::Subscription, $v->detectType(['subscription_data' => ['id' => 1], 'trigger_type' => 'suspended']));
        $this->assertSame(CallbackType::TransactionResponse, $v->detectType([], ['success' => 'true', 'hmac' => 'x']));
        $this->assertNull($v->detectType([], []));
    }

    public function test_a_processed_callback_can_be_verified_from_its_wrapper(): void
    {
        $v = new PaymobHmac('test-secret');
        $payload = ['type' => 'TRANSACTION', 'obj' => self::OBJ];

        $this->assertTrue($v->verifyCallback(CallbackType::Transaction, $payload, ['hmac' => self::EXPECTED_HMAC]));
        $this->assertTrue($v->verifyCallback(CallbackType::Transaction, $payload, [], self::EXPECTED_HMAC));
        $this->assertFalse($v->verifyCallback(CallbackType::Transaction, $payload, []));
    }
}
