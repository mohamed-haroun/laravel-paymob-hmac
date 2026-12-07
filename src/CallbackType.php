<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac;

/**
 * The four callbacks Paymob signs, and where each one keeps its signature.
 */
enum CallbackType: string
{
    /** POST "Transaction Processed": {"type": "TRANSACTION", "obj": {...}}, signature in ?hmac=. */
    case Transaction = 'transaction';

    /** GET "Transaction Response": flat query parameters, signature in ?hmac=. */
    case TransactionResponse = 'transaction_response';

    /** POST card token: {"type": "TOKEN", "obj": {...}}, signature in ?hmac=. */
    case CardToken = 'card_token';

    /** POST subscription update: {"subscription_data": {...}, "trigger_type": ..., "hmac": ...}. */
    case Subscription = 'subscription';
}
