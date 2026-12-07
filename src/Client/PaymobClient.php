<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Client;

use Illuminate\Http\Client\Factory;
use MohamedHaroun\PaymobHmac\Exceptions\PaymobException;

/**
 * A thin client for the Paymob Accept API: intentions, saved cards, subscriptions.
 *
 * Paymob uses two credentials, and so does this client:
 * - the secret key, sent as `Authorization: Token ...`, for the intention endpoints;
 * - the API key, exchanged for a bearer token at /api/auth/tokens, for the
 *   subscription endpoints.
 *
 * Every method returns Paymob's decoded JSON, and throws PaymobException when
 * the API answers with an error status.
 *
 * @see https://developers.paymob.com/paymob-docs/developers/intention-apis
 */
final class PaymobClient
{
    private ?string $token = null;

    public function __construct(
        private readonly Factory $http,
        private readonly array $config = [],
    ) {
    }

    // ---------------------------------------------------------------- auth --

    /** The bearer token for the subscription endpoints, cached for the request's lifetime. */
    public function authToken(bool $refresh = false): string
    {
        if ($this->token !== null && ! $refresh) {
            return $this->token;
        }

        $response = $this->send('POST', '/api/auth/tokens', ['api_key' => $this->config('api_key')]);
        $token = $response['token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw PaymobException::unexpected('Paymob did not return an auth token.', $response);
        }

        return $this->token = $token;
    }

    public function forgetAuthToken(): void
    {
        $this->token = null;
    }

    // ---------------------------------------------------------- intentions --

    /** Create a payment intention. The response carries `client_secret` and `intention_order_id`. */
    public function createIntention(array $payload): array
    {
        return $this->send('POST', '/v1/intention/', $payload, $this->secretKeyHeaders());
    }

    /** Update an intention that has not been paid yet. */
    public function updateIntention(string $clientSecret, array $payload): array
    {
        return $this->send('PUT', '/v1/intention/'.$clientSecret, $payload, $this->secretKeyHeaders());
    }

    /** The Unified Checkout URL to redirect the customer to. */
    public function checkoutUrl(string $clientSecret): string
    {
        return $this->baseUrl().'/unifiedcheckout/?publicKey='.rawurlencode($this->config('public_key'))
            .'&clientSecret='.rawurlencode($clientSecret);
    }

    // -------------------------------------------------------- saved cards ---

    /** An intention that offers the customer their saved card in the checkout (CIT). */
    public function createCardIntention(array $payload, string $cardToken): array
    {
        $payload['card_tokens'] = array_values(array_unique([...($payload['card_tokens'] ?? []), $cardToken]));

        return $this->createIntention($payload);
    }

    /** The MOTO payment token from an MIT intention response, to hand to payWithSavedCard(). */
    public function mitPaymentToken(array $intention): ?string
    {
        $key = $intention['payment_keys'][0]['key'] ?? null;

        return is_string($key) ? $key : null;
    }

    /**
     * Charge a saved card with no customer present (MIT).
     *
     * Create the intention with your MOTO integration id first, then pass the
     * card token and the intention's `payment_keys[0].key` here.
     */
    public function payWithSavedCard(string $paymentToken, string $cardToken): array
    {
        return $this->send('POST', '/api/acceptance/payments/pay', [
            'source' => ['identifier' => $cardToken, 'subtype' => 'TOKEN'],
            'payment_token' => $paymentToken,
        ]);
    }

    // ------------------------------------------------------- subscriptions --

    /** @param array{frequency:int, name:string, amount_cents:int, integration:int, ...} $plan */
    public function createSubscriptionPlan(array $plan): array
    {
        return $this->send('POST', '/api/acceptance/subscription-plans', $plan, $this->bearerHeaders());
    }

    public function subscriptionPlans(): array
    {
        return $this->send('GET', '/api/acceptance/subscription-plans', [], $this->bearerHeaders());
    }

    public function updateSubscriptionPlan(int $planId, array $plan): array
    {
        return $this->send('PUT', '/api/acceptance/subscription-plans/'.$planId, $plan, $this->bearerHeaders());
    }

    public function suspendSubscriptionPlan(int $planId): array
    {
        return $this->send('POST', '/api/acceptance/subscription-plans/'.$planId.'/suspend', [], $this->bearerHeaders());
    }

    public function resumeSubscriptionPlan(int $planId): array
    {
        return $this->send('POST', '/api/acceptance/subscription-plans/'.$planId.'/resume', [], $this->bearerHeaders());
    }

    /** Send every subscription update for this plan to $url. */
    public function registerWebhook(int $planId, string $url): array
    {
        return $this->send('POST', '/api/acceptance/subscription-plans/'.$planId.'/register_webhook', ['url' => $url], $this->bearerHeaders());
    }

    public function subscription(int $subscriptionId): array
    {
        return $this->send('GET', '/api/acceptance/subscriptions/'.$subscriptionId, [], $this->bearerHeaders());
    }

    /** @param array{amount_cents?:int, ends_at?:string, next_billing?:string} $changes */
    public function updateSubscription(int $subscriptionId, array $changes): array
    {
        return $this->send('PUT', '/api/acceptance/subscriptions/'.$subscriptionId, $changes, $this->bearerHeaders());
    }

    public function suspendSubscription(int $subscriptionId): array
    {
        return $this->send('POST', '/api/acceptance/subscriptions/'.$subscriptionId.'/suspend', [], $this->bearerHeaders());
    }

    public function resumeSubscription(int $subscriptionId): array
    {
        return $this->send('POST', '/api/acceptance/subscriptions/'.$subscriptionId.'/resume', [], $this->bearerHeaders());
    }

    public function cancelSubscription(int $subscriptionId): array
    {
        return $this->send('POST', '/api/acceptance/subscriptions/'.$subscriptionId.'/cancel', [], $this->bearerHeaders());
    }

    public function lastSubscriptionTransaction(int $subscriptionId): array
    {
        return $this->send('GET', '/api/acceptance/subscriptions/'.$subscriptionId.'/last-transaction', [], $this->bearerHeaders());
    }

    public function subscriptionTransactions(int $subscriptionId): array
    {
        return $this->send('GET', '/api/acceptance/subscriptions/'.$subscriptionId.'/transactions', [], $this->bearerHeaders());
    }

    /** The cards saved on a subscription. Each card's `id` is what the next two methods take. */
    public function subscriptionCards(int $subscriptionId): array
    {
        return $this->send('GET', '/api/acceptance/subscriptions/'.$subscriptionId.'/card-tokens', [], $this->bearerHeaders());
    }

    /** @param int|string $cardId the card id from subscriptionCards(), not the token */
    public function deleteSecondaryCard(int $subscriptionId, int|string $cardId): array
    {
        return $this->send('POST', '/api/acceptance/subscriptions/'.$subscriptionId.'/delete-card', ['card' => $cardId], $this->bearerHeaders());
    }

    /** @param int|string $cardId the card id from subscriptionCards(), not the token */
    public function changePrimaryCard(int $subscriptionId, int|string $cardId): array
    {
        return $this->send('POST', '/api/acceptance/subscriptions/'.$subscriptionId.'/change-primary-card', ['card' => $cardId], $this->bearerHeaders());
    }

    // ------------------------------------------------------------ plumbing --

    private function send(string $method, string $path, array $payload = [], array $headers = []): array
    {
        $request = $this->http
            ->timeout((int) ($this->config['timeout'] ?? 15))
            ->acceptJson()
            ->withHeaders($headers);

        $response = match ($method) {
            'GET' => $request->get($this->baseUrl().$path),
            'PUT' => $request->put($this->baseUrl().$path, $payload),
            'DELETE' => $request->delete($this->baseUrl().$path, $payload),
            default => $request->post($this->baseUrl().$path, $payload),
        };

        if ($response->failed()) {
            throw PaymobException::fromResponse($response);
        }

        return (array) ($response->json() ?? []);
    }

    private function secretKeyHeaders(): array
    {
        return ['Authorization' => 'Token '.$this->config('secret_key')];
    }

    private function bearerHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->authToken()];
    }

    private function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://accept.paymob.com'), '/');
    }

    private function config(string $key): string
    {
        $value = $this->config[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
