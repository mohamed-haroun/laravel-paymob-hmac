<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Facades;

use Illuminate\Support\Facades\Facade;
use MohamedHaroun\PaymobHmac\Client\PaymobClient;

/**
 * @method static string authToken(bool $refresh = false)
 * @method static array createIntention(array $payload)
 * @method static array updateIntention(string $clientSecret, array $payload)
 * @method static string checkoutUrl(string $clientSecret)
 * @method static array createCardIntention(array $payload, string $cardToken)
 * @method static string|null mitPaymentToken(array $intention)
 * @method static array payWithSavedCard(string $paymentToken, string $cardToken)
 * @method static array createSubscriptionPlan(array $plan)
 * @method static array subscriptionPlans()
 * @method static array updateSubscriptionPlan(int $planId, array $plan)
 * @method static array suspendSubscriptionPlan(int $planId)
 * @method static array resumeSubscriptionPlan(int $planId)
 * @method static array registerWebhook(int $planId, string $url)
 * @method static array subscription(int $subscriptionId)
 * @method static array updateSubscription(int $subscriptionId, array $changes)
 * @method static array suspendSubscription(int $subscriptionId)
 * @method static array resumeSubscription(int $subscriptionId)
 * @method static array cancelSubscription(int $subscriptionId)
 * @method static array lastSubscriptionTransaction(int $subscriptionId)
 * @method static array subscriptionTransactions(int $subscriptionId)
 * @method static array subscriptionCards(int $subscriptionId)
 * @method static array deleteSecondaryCard(int $subscriptionId, int|string $cardId)
 * @method static array changePrimaryCard(int $subscriptionId, int|string $cardId)
 *
 * @see PaymobClient
 */
final class Paymob extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PaymobClient::class;
    }
}
