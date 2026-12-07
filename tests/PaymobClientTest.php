<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Tests;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use MohamedHaroun\PaymobHmac\Client\PaymobClient;
use MohamedHaroun\PaymobHmac\Exceptions\PaymobException;
use PHPUnit\Framework\TestCase;

final class PaymobClientTest extends TestCase
{
    private function client(Factory $factory, array $overrides = []): PaymobClient
    {
        return new PaymobClient($factory, array_merge([
            'base_url' => 'https://accept.paymob.com',
            'api_key' => 'api-key',
            'secret_key' => 'secret-key',
            'public_key' => 'public-key',
            'timeout' => 5,
        ], $overrides));
    }

    public function test_it_exchanges_the_api_key_for_a_bearer_token_and_caches_it(): void
    {
        $factory = new Factory();
        $factory->fake(['*/api/auth/tokens' => Factory::response(['token' => 'bearer-1'])]);

        $client = $this->client($factory);

        $this->assertSame('bearer-1', $client->authToken());
        $this->assertSame('bearer-1', $client->authToken());
        $this->assertSame('bearer-1', $client->authToken(true));

        $factory->assertSentCount(2);
        $factory->assertSent(fn (Request $request) => $request->url() === 'https://accept.paymob.com/api/auth/tokens'
            && $request['api_key'] === 'api-key');
    }

    public function test_it_fails_when_paymob_returns_no_token(): void
    {
        $factory = new Factory();
        $factory->fake(['*/api/auth/tokens' => Factory::response(['message' => 'nope'])]);

        $this->expectException(PaymobException::class);

        $this->client($factory)->authToken();
    }

    public function test_it_creates_an_intention_with_the_secret_key(): void
    {
        $factory = new Factory();
        $factory->fake(['*/v1/intention/' => Factory::response(['id' => 99, 'client_secret' => 'cs_1'])]);

        $response = $this->client($factory)->createIntention([
            'amount' => 1000,
            'currency' => 'EGP',
            'payment_methods' => [4097558],
        ]);

        $this->assertSame('cs_1', $response['client_secret']);
        $factory->assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://accept.paymob.com/v1/intention/'
            && $request->hasHeader('Authorization', 'Token secret-key')
            && $request['amount'] === 1000
            && $request['payment_methods'] === [4097558]);
    }

    public function test_it_builds_the_unified_checkout_url(): void
    {
        $this->assertSame(
            'https://accept.paymob.com/unifiedcheckout/?publicKey=public-key&clientSecret=cs_1',
            $this->client(new Factory())->checkoutUrl('cs_1')
        );
    }

    public function test_a_cit_intention_carries_the_saved_card_token(): void
    {
        $factory = new Factory();
        $factory->fake(['*/v1/intention/' => Factory::response(['client_secret' => 'cs_2'])]);

        $this->client($factory)->createCardIntention(['amount' => 500, 'card_tokens' => ['old']], 'tok_1');

        $factory->assertSent(fn (Request $request) => $request['card_tokens'] === ['old', 'tok_1']);
    }

    public function test_it_reads_the_moto_payment_token_out_of_an_intention(): void
    {
        $client = $this->client(new Factory());

        $this->assertSame('pk_1', $client->mitPaymentToken(['payment_keys' => [['key' => 'pk_1', 'integration' => 1]]]));
        $this->assertNull($client->mitPaymentToken(['payment_keys' => []]));
        $this->assertNull($client->mitPaymentToken([]));
    }

    public function test_it_charges_a_saved_card_with_no_customer_present(): void
    {
        $factory = new Factory();
        $factory->fake(['*/api/acceptance/payments/pay' => Factory::response(['id' => 777, 'success' => true])]);

        $response = $this->client($factory)->payWithSavedCard('payment-token', 'card-token');

        $this->assertTrue($response['success']);
        $factory->assertSent(fn (Request $request) => $request->url() === 'https://accept.paymob.com/api/acceptance/payments/pay'
            && $request['source'] === ['identifier' => 'card-token', 'subtype' => 'TOKEN']
            && $request['payment_token'] === 'payment-token');
    }

    public function test_subscription_calls_use_the_bearer_token(): void
    {
        $factory = new Factory();
        $factory->fake([
            '*/api/auth/tokens' => Factory::response(['token' => 'bearer-1']),
            '*/api/acceptance/subscription-plans' => Factory::response(['id' => 1186]),
            '*/api/acceptance/subscriptions/1264/cancel' => Factory::response(['state' => 'canceled']),
        ]);

        $client = $this->client($factory);

        $this->assertSame(1186, $client->createSubscriptionPlan([
            'frequency' => 30,
            'name' => 'Monthly',
            'amount_cents' => 5000,
            'integration' => 4565330,
        ])['id']);

        $this->assertSame('canceled', $client->cancelSubscription(1264)['state']);

        $factory->assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://accept.paymob.com/api/acceptance/subscription-plans'
            && $request->hasHeader('Authorization', 'Bearer bearer-1')
            && $request['frequency'] === 30);

        $factory->assertSent(fn (Request $request) => $request->url() === 'https://accept.paymob.com/api/acceptance/subscriptions/1264/cancel'
            && $request->hasHeader('Authorization', 'Bearer bearer-1'));
    }

    public function test_it_reads_subscription_cards_and_changes_the_primary_one(): void
    {
        $factory = new Factory();
        $factory->fake([
            '*/api/auth/tokens' => Factory::response(['token' => 'bearer-1']),
            '*/api/acceptance/subscriptions/1264/card-tokens' => Factory::response([['id' => 555, 'masked_pan' => 'xxxx-2346']]),
            '*/api/acceptance/subscriptions/1264/change-primary-card' => Factory::response(['state' => 'active']),
        ]);

        $client = $this->client($factory);

        $this->assertSame(555, $client->subscriptionCards(1264)[0]['id']);
        $client->changePrimaryCard(1264, 555);

        $factory->assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://accept.paymob.com/api/acceptance/subscriptions/1264/card-tokens');

        $factory->assertSent(fn (Request $request) => $request->url() === 'https://accept.paymob.com/api/acceptance/subscriptions/1264/change-primary-card'
            && $request['card'] === 555);
    }

    public function test_it_registers_a_webhook_on_a_plan(): void
    {
        $factory = new Factory();
        $factory->fake([
            '*/api/auth/tokens' => Factory::response(['token' => 'bearer-1']),
            '*/register_webhook' => Factory::response(['message' => 'ok']),
        ]);

        $this->client($factory)->registerWebhook(1186, 'https://example.com/paymob/subscription');

        $factory->assertSent(fn (Request $request) => $request->url() === 'https://accept.paymob.com/api/acceptance/subscription-plans/1186/register_webhook'
            && $request['url'] === 'https://example.com/paymob/subscription');
    }

    public function test_an_error_status_becomes_an_exception_with_the_status_and_body(): void
    {
        $factory = new Factory();
        $factory->fake([
            '*/api/auth/tokens' => Factory::response(['token' => 'bearer-1']),
            '*/api/acceptance/subscription-plans' => Factory::response(['detail' => 'bad plan'], 422),
        ]);

        try {
            $this->client($factory)->createSubscriptionPlan(['frequency' => 3]);
            $this->fail('Expected a PaymobException.');
        } catch (PaymobException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(['detail' => 'bad plan'], $e->payload);
            $this->assertSame('Paymob returned HTTP 422.', $e->getMessage());
        }
    }
}
