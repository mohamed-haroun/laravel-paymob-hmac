# laravel-paymob-hmac

Part of [Arabikit](https://mohamed-haroun.github.io/arabikit/), Arabic-first Laravel packages.

Verify every Paymob callback signature in Laravel, and drive Paymob Accept from the same package: intentions, saved cards (CIT and MIT), and subscriptions.

[العربية](#بالعربي) | English

- All four signed callbacks: Transaction Processed (POST), Transaction Response (GET), Card Token, Subscription
- HMAC-SHA512, constant-time comparison, no extra dependencies
- Route middleware or a plain class you can call anywhere
- Tested against the samples Paymob publishes in its docs
- A small API client for intentions, saved cards and subscriptions
- Laravel 11, 12 and 13 (tested on 12 and 13), PHP 8.2+

## Install

```bash
composer require mohamed-haroun/laravel-paymob-hmac
php artisan vendor:publish --tag=paymob-hmac-config
```

## Configure

`config/paymob-hmac.php` holds everything; the defaults read these env values:

```env
# Dashboard > Settings > API Keys > HMAC Secret. Required to verify callbacks.
PAYMOB_HMAC_SECRET=your-secret

# Only needed if you use the API client.
PAYMOB_API_KEY=            # subscriptions: exchanged for a bearer token
PAYMOB_SECRET_KEY=         # intentions: sent as "Authorization: Token ..."
PAYMOB_PUBLIC_KEY=         # the Unified Checkout link
PAYMOB_INTEGRATION_ID=     # your card integration id
PAYMOB_MOTO_INTEGRATION_ID= # your MOTO integration id, for merchant-initiated charges
PAYMOB_BASE_URL=https://accept.paymob.com
```

Set values in the config file instead of the env if you prefer; the package only reads config. Two extra keys: `failure_status` (default `401`) and `signature_parameter` (default `hmac`).

## Verify a callback

One middleware covers all four callbacks, because it reads the signature from wherever Paymob puts it:

```php
use MohamedHaroun\PaymobHmac\Http\Middleware\VerifyPaymobHmac;

Route::post('/paymob/callback', PaymobCallbackController::class)
    ->middleware(VerifyPaymobHmac::class);

Route::get('/paymob/response', PaymobResponseController::class)
    ->middleware(VerifyPaymobHmac::class);
```

A bad or missing signature gets a JSON `401` and your controller never runs. A verified callback is attached to the request:

```php
public function __invoke(Request $request)
{
    $callback = $request->attributes->get('paymob_callback');

    $callback->type;            // CallbackType::Transaction | TransactionResponse | CardToken | Subscription
    $callback->verified;        // always true here
    $callback->transactionId(); // obj.id, or id on a GET response
    $callback->orderId();       // order.id, or order_id
    $callback->success();       // true / false / null
    $callback->cardToken();     // on a card token callback
    $callback->subscriptionId();// on a subscription callback
    $callback->triggerType();   // suspended, canceled, "Successful Transaction", ...
}
```

Without the middleware, verify directly:

```php
use MohamedHaroun\PaymobHmac\PaymobHmac;

$verifier = app(PaymobHmac::class);

$ok = $verifier->verify($request->json('obj'), $request->query('hmac'));   // transaction processed
$ok = $verifier->verifyCallback(CallbackType::CardToken, $request->all(), $request->query()); // any type
```

## What each callback signs

Transaction Processed (POST), 20 fields of `obj`, in this order:

`amount_cents, created_at, currency, error_occured, has_parent_transaction, id, integration_id, is_3d_secure, is_auth, is_capture, is_refunded, is_standalone_payment, is_voided, order.id, owner, pending, source_data.pan, source_data.sub_type, source_data.type, success`

Transaction Response (GET) signs the same 20 in the same order, from the query parameters, with `id` and `order_id` in the two id slots.

Card Token (POST), 8 fields of `obj`:

`card_subtype, created_at, email, id, masked_pan, merchant_id, order_id, token`

Subscription (POST), the signature is in the body as `hmac` and signs:

`{trigger_type}for{subscription_data.id}` — for example `suspendedfor1264`.

Booleans are signed as `true` / `false` and a null or missing value as an empty string. PHP rewrites dots to underscores in query parameters, so a GET response arrives as `source_data_pan`; the verifier accepts both spellings.

Verify the signature, then make the update idempotent: store `obj.id` with a unique constraint so a retried callback cannot fulfil an order twice.

## Saved cards

Saving a card starts with a normal intention. The card token comes back in a `TOKEN` callback:

```php
use MohamedHaroun\PaymobHmac\Client\PaymobClient;

$paymob = app(PaymobClient::class);

$intention = $paymob->createIntention([
    'amount' => 10000,
    'currency' => 'EGP',
    'payment_methods' => [config('paymob-hmac.api.integration_id')],
    'items' => [['name' => 'Order 12', 'amount' => 10000, 'quantity' => 1]],
    'billing_data' => [/* first_name, last_name, phone_number, email are mandatory */],
    'notification_url' => route('paymob.callback'),
    'redirection_url' => route('paymob.response'),
]);

return redirect($paymob->checkoutUrl($intention['client_secret']));
```

Charging a saved card with the customer present (CIT) is the same flow with the token added, and the customer confirms in the checkout:

```php
$intention = $paymob->createCardIntention($payload, $cardToken);
return redirect($paymob->checkoutUrl($intention['client_secret']));
```

Charging a saved card with no customer present (MIT) uses your MOTO integration:

```php
$intention = $paymob->createIntention($payloadWithMotoIntegration);
$paymentToken = $paymob->mitPaymentToken($intention);   // payment_keys[0].key

$paymob->payWithSavedCard($paymentToken, $cardToken);
```

## Subscriptions

```php
$paymob->createSubscriptionPlan([
    'frequency' => 30,          // 7, 15, 30, 60, 90, 180 or 360
    'name' => 'Monthly',
    'amount_cents' => 5000,
    'integration' => config('paymob-hmac.api.moto_integration_id'),
    'webhook_url' => route('paymob.subscription'),
]);

$paymob->registerWebhook($planId, route('paymob.subscription'));
$paymob->subscription($subscriptionId);
$paymob->subscriptionCards($subscriptionId);
$paymob->changePrimaryCard($subscriptionId, $cardId);
$paymob->suspendSubscription($subscriptionId);
$paymob->resumeSubscription($subscriptionId);
$paymob->cancelSubscription($subscriptionId);
```

There is also `subscriptionPlans()`, `updateSubscriptionPlan()`, `suspendSubscriptionPlan()`, `resumeSubscriptionPlan()`, `updateSubscription()`, `lastSubscriptionTransaction()`, `subscriptionTransactions()`, `deleteSecondaryCard()`, and `updateIntention()`. Subscription endpoints use the bearer token from your API key, which the client fetches once and caches; intentions use the secret key. Failures throw `MohamedHaroun\PaymobHmac\Exceptions\PaymobException` with `->status` and `->payload`.

## What this package does not do

- Refund, void and capture. Paymob publishes them in a Postman collection without an auth header, unlike the rest of the API, and that was not enough to build them correctly. Use the collection until the auth requirement is confirmed.
- Retries, queues or storing transactions. Those belong in your application.
- Live API calls in the test suite: every HTTP call in the tests is faked.

## Tests

```bash
composer install && vendor/bin/phpunit
```

38 tests: the published Paymob samples for the transaction and card token callbacks, the subscription string, the GET response shape, type detection, tampering and missing signatures, the middleware for all four callbacks, the client's URLs, headers and bodies, and a real Laravel app through Testbench (config publishing, container bindings, and a signed callback travelling through the router and the middleware). The suite passes on Laravel 12 and Laravel 13. Laravel 11 is allowed by composer.json but was not run here: every 11.x release is currently blocked by Composer's security-advisory policy.

## Upgrading from 1.x

- The config file keeps its name and its `secret` key, and adds `failure_status`, `signature_parameter` and the `api` section. Publish it again to get the new keys.
- `VerifyPaymobHmac` keeps its name and now verifies all four callbacks; on failure it returns a JSON `401` instead of aborting with an empty body.
- `PaymobHmac::FIELDS` still exists. It is deprecated in favour of `TRANSACTION_FIELDS`, `RESPONSE_FIELDS` and `CARD_TOKEN_FIELDS`.
- `verify($obj, $hmac)` behaves as before.

## بالعربي

الحزمة بتتحقق من توقيع كل إشعارات Paymob في لارافيل، وبتديك كمان عميل صغير للـ API: intentions، الكروت المحفوظة (CIT و MIT)، والاشتراكات.

```bash
composer require mohamed-haroun/laravel-paymob-hmac
php artisan vendor:publish --tag=paymob-hmac-config
```

حط الـ HMAC Secret من لوحة Paymob (Settings > API Keys) في `.env`:

```env
PAYMOB_HMAC_SECRET=your-secret
```

وبعدين حط الـ middleware على راوت الـ callback:

```php
Route::post('/paymob/callback', PaymobCallbackController::class)
    ->middleware(\MohamedHaroun\PaymobHmac\Http\Middleware\VerifyPaymobHmac::class);
```

الـ middleware بيغطي الأربعة: Transaction Processed (POST)، Transaction Response (GET)، Card Token، والاشتراكات. أي توقيع غلط أو ناقص بيرجع 401 بـ JSON، والكنترولر مش بيشتغل. والإشعار اللي عدّ بيتحط على الريبوست باسم `paymob_callback` وفيه `transactionId()` و`orderId()` و`success()` و`cardToken()` و`subscriptionId()`.

الحاجات اللي الحزمة مش بتعملها: refund وvoid وcapture (Paymob نفسها بتنشرهم في Postman من غير auth header، وده مش كفاية عشان نبنيهم صح)، ومفيش retries ولا تخزين للترانزاكشنز، والتستات كلها بـ HTTP مزيف مش نداءات حقيقية.

## License

MIT
