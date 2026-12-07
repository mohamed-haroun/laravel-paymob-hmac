<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Tests;

use Illuminate\Http\Request;
use MohamedHaroun\PaymobHmac\Client\PaymobClient;
use MohamedHaroun\PaymobHmac\Http\Middleware\VerifyPaymobHmac;
use MohamedHaroun\PaymobHmac\PaymobHmac;
use MohamedHaroun\PaymobHmac\PaymobHmacServiceProvider;
use Orchestra\Testbench\TestCase;

final class LaravelIntegrationTest extends TestCase
{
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

    protected function getPackageProviders($app): array
    {
        return [PaymobHmacServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('paymob-hmac.secret', 'test-secret');
        $app['config']->set('paymob-hmac.api.base_url', 'https://accept.paymob.com');
    }

    protected function defineRoutes($router): void
    {
        $router->post('/paymob/callback', fn (Request $request) => [
            'order' => $request->attributes->get('paymob_callback')->orderId(),
            'transaction' => $request->attributes->get('paymob_callback')->transactionId(),
            'success' => $request->attributes->get('paymob_callback')->success(),
        ])->middleware(VerifyPaymobHmac::class);

        $router->get('/paymob/response', fn (Request $request) => [
            'order' => $request->attributes->get('paymob_callback')->orderId(),
        ])->middleware(VerifyPaymobHmac::class);

        $router->post('/paymob/subscription', fn (Request $request) => [
            'subscription' => $request->attributes->get('paymob_callback')->subscriptionId(),
            'trigger' => $request->attributes->get('paymob_callback')->triggerType(),
        ])->middleware(VerifyPaymobHmac::class);
    }

    public function test_the_config_file_and_bindings_are_registered(): void
    {
        $this->assertSame('test-secret', config('paymob-hmac.secret'));
        $this->assertSame(401, config('paymob-hmac.failure_status'));
        $this->assertSame('hmac', config('paymob-hmac.signature_parameter'));

        $this->assertInstanceOf(PaymobHmac::class, $this->app->make(PaymobHmac::class));
        $this->assertInstanceOf(PaymobClient::class, $this->app->make(PaymobClient::class));
        $this->assertInstanceOf(VerifyPaymobHmac::class, $this->app->make(VerifyPaymobHmac::class));
    }

    public function test_a_signed_transaction_callback_reaches_the_route(): void
    {
        $signature = $this->app->make(PaymobHmac::class)->sign(self::OBJ);

        $this->postJson('/paymob/callback?hmac='.$signature, ['type' => 'TRANSACTION', 'obj' => self::OBJ])
            ->assertOk()
            ->assertExactJson(['order' => 4778239, 'transaction' => 2556706, 'success' => true]);
    }

    public function test_a_forged_callback_never_reaches_the_route(): void
    {
        $this->postJson('/paymob/callback?hmac=forged', ['type' => 'TRANSACTION', 'obj' => self::OBJ])
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Invalid Paymob signature.']);
    }

    public function test_a_signed_get_response_callback_reaches_the_route(): void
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
            'source_data_pan' => '2346',
            'source_data_sub_type' => 'MasterCard',
            'source_data_type' => 'card',
            'success' => 'true',
        ];

        $signature = $this->app->make(PaymobHmac::class)->sign($query, PaymobHmac::RESPONSE_FIELDS);

        $this->get('/paymob/response?'.http_build_query($query + ['hmac' => $signature]))
            ->assertOk()
            ->assertExactJson(['order' => 4778239]);
    }

    public function test_a_signed_subscription_callback_reaches_the_route(): void
    {
        $this->postJson('/paymob/subscription', [
            'paymob_request_id' => 'df9e4ecf-12e0-4925-b258-65423f32bc98',
            'subscription_data' => ['id' => 1264],
            'trigger_type' => 'suspended',
            'hmac' => hash_hmac('sha512', 'suspendedfor1264', 'test-secret'),
        ])
            ->assertOk()
            ->assertExactJson(['subscription' => 1264, 'trigger' => 'suspended']);
    }

    public function test_the_failure_status_comes_from_the_config_file(): void
    {
        config(['paymob-hmac.failure_status' => 403]);

        $this->postJson('/paymob/callback?hmac=forged', ['type' => 'TRANSACTION', 'obj' => self::OBJ])
            ->assertStatus(403);
    }
}
