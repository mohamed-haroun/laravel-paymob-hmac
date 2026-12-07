<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Tests;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use MohamedHaroun\PaymobHmac\Callback;
use MohamedHaroun\PaymobHmac\CallbackType;
use MohamedHaroun\PaymobHmac\Http\Middleware\VerifyPaymobHmac;
use MohamedHaroun\PaymobHmac\PaymobHmac;
use PHPUnit\Framework\TestCase;

final class VerifyPaymobHmacTest extends TestCase
{
    private const SECRET = 'test-secret';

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

    private function middleware(): VerifyPaymobHmac
    {
        return new VerifyPaymobHmac(new PaymobHmac(self::SECRET));
    }

    private function post(string $uri, array $payload, array $headers = ['CONTENT_TYPE' => 'application/json']): Request
    {
        return Request::create($uri, 'POST', [], [], [], $headers, json_encode($payload));
    }

    public function test_a_signed_transaction_callback_passes_and_is_attached_to_the_request(): void
    {
        $signature = (new PaymobHmac(self::SECRET))->sign(self::OBJ);
        $request = $this->post('/paymob/callback?hmac='.$signature, ['type' => 'TRANSACTION', 'obj' => self::OBJ]);

        $response = $this->middleware()->handle($request, fn () => new Response('ok'));

        $this->assertSame(200, $response->getStatusCode());

        $callback = $request->attributes->get('paymob_callback');

        $this->assertInstanceOf(Callback::class, $callback);
        $this->assertTrue($callback->verified);
        $this->assertSame(CallbackType::Transaction, $callback->type);
        $this->assertSame(2556706, $callback->transactionId());
        $this->assertSame(4778239, $callback->orderId());
        $this->assertTrue($callback->success());
    }

    public function test_a_forged_transaction_callback_is_rejected(): void
    {
        $request = $this->post('/paymob/callback?hmac=deadbeef', ['type' => 'TRANSACTION', 'obj' => self::OBJ]);

        $response = $this->middleware()->handle($request, fn () => new Response('ok'));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(['message' => 'Invalid Paymob signature.'], json_decode((string) $response->getContent(), true));
        $this->assertNull($request->attributes->get('paymob_callback'));
    }

    public function test_a_callback_with_no_signature_is_rejected(): void
    {
        $request = $this->post('/paymob/callback', ['type' => 'TRANSACTION', 'obj' => self::OBJ]);

        $this->assertSame(401, $this->middleware()->handle($request, fn () => new Response('ok'))->getStatusCode());
    }

    public function test_a_signed_card_token_callback_passes(): void
    {
        $obj = [
            'id' => 17233884,
            'token' => '0c045bd5330aa3d666d72830d4bcf0e60e10902df9fb2340af978bbf',
            'masked_pan' => 'xxxx-xxxx-xxxx-2346',
            'merchant_id' => 164295,
            'card_subtype' => 'MasterCard',
            'created_at' => '2026-11-16T10:44:52.523591',
            'email' => 'example.test@example.com',
            'order_id' => '655608785',
        ];

        $signature = (new PaymobHmac(self::SECRET))->sign($obj, PaymobHmac::CARD_TOKEN_FIELDS);
        $request = $this->post('/paymob/token?hmac='.$signature, ['type' => 'TOKEN', 'obj' => $obj]);

        $response = $this->middleware()->handle($request, fn () => new Response('ok'));
        $callback = $request->attributes->get('paymob_callback');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(CallbackType::CardToken, $callback->type);
        $this->assertSame('0c045bd5330aa3d666d72830d4bcf0e60e10902df9fb2340af978bbf', $callback->cardToken());
        $this->assertSame(655608785, $callback->orderId());
    }

    public function test_a_signed_get_response_callback_passes(): void
    {
        $query = [
            'amount_cents' => '100',
            'created_at' => '2020-03-25T18:39:44.719228',
            'currency' => 'EGP',
            'error_occured' => 'false',
            'has_parent_transaction' => 'false',
            'id' => '2556706',
            'integration_id' => '6741',
            'is_3d_secure' => 'true',
            'is_auth' => 'false',
            'is_capture' => 'false',
            'is_refunded' => 'false',
            'is_standalone_payment' => 'true',
            'is_voided' => 'false',
            'order_id' => '4778239',
            'owner' => '4705',
            'pending' => 'false',
            'source_data.pan' => '2346',
            'source_data.sub_type' => 'MasterCard',
            'source_data.type' => 'card',
            'success' => 'true',
        ];

        $signature = (new PaymobHmac(self::SECRET))->sign($query, PaymobHmac::RESPONSE_FIELDS);
        $request = Request::create('/paymob/response?'.http_build_query($query + ['hmac' => $signature]), 'GET');

        $response = $this->middleware()->handle($request, fn () => new Response('ok'));
        $callback = $request->attributes->get('paymob_callback');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(CallbackType::TransactionResponse, $callback->type);
        $this->assertSame(2556706, $callback->transactionId());
        $this->assertSame(4778239, $callback->orderId());
    }

    public function test_a_signed_subscription_callback_passes_with_its_signature_in_the_body(): void
    {
        $payload = [
            'paymob_request_id' => 'df9e4ecf-12e0-4925-b258-65423f32bc98',
            'subscription_data' => ['id' => 1264, 'state' => 'suspended'],
            'trigger_type' => 'suspended',
            'hmac' => hash_hmac('sha512', 'suspendedfor1264', self::SECRET),
        ];

        $request = $this->post('/paymob/subscription', $payload);

        $response = $this->middleware()->handle($request, fn () => new Response('ok'));
        $callback = $request->attributes->get('paymob_callback');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(CallbackType::Subscription, $callback->type);
        $this->assertSame(1264, $callback->subscriptionId());
        $this->assertSame('suspended', $callback->triggerType());
    }

    public function test_an_unsigned_subscription_callback_is_rejected(): void
    {
        $payload = [
            'subscription_data' => ['id' => 1264],
            'trigger_type' => 'suspended',
            'hmac' => hash_hmac('sha512', 'suspendedfor1264', 'another-secret'),
        ];

        $this->assertSame(401, $this->middleware()->handle($this->post('/paymob/subscription', $payload), fn () => new Response('ok'))->getStatusCode());
    }

    public function test_the_failure_status_and_parameter_name_are_configurable(): void
    {
        $middleware = new VerifyPaymobHmac(new PaymobHmac(self::SECRET), 403, 'signature');
        $request = $this->post('/paymob/callback?signature=nope', ['type' => 'TRANSACTION', 'obj' => self::OBJ]);

        $this->assertSame(403, $middleware->handle($request, fn () => new Response('ok'))->getStatusCode());
    }
}
