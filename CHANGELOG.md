# Changelog

## 2.0.0 - 2026-12-07

- Verify all four Paymob callbacks: Transaction Processed (POST), Transaction Response (GET), Card Token, and Subscription. The signature comes from the query string for the first three and from the body for subscriptions.
- A `Callback` value object is attached to the request as `paymob_callback`, with `transactionId()`, `orderId()`, `success()`, `cardToken()`, `subscriptionId()` and `triggerType()`.
- New `PaymobClient`: intentions, saved cards (CIT and MIT), subscription plans and subscriptions.
- The config file gains `failure_status`, `signature_parameter` and an `api` section.
- Dotted query keys still verify after PHP rewrites them to underscores (`source_data.pan` becomes `source_data_pan`).
- Laravel 13 support, alongside 11 and 12.
- Breaking: the middleware returns a JSON `401` instead of aborting with an empty body.
- Breaking: a missing or empty secret now always fails verification.

## 1.0.0

- Transaction Processed callback verification, middleware and verifier class.
