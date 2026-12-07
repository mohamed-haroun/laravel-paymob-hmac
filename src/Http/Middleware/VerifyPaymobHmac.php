<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use MohamedHaroun\PaymobHmac\Callback;
use MohamedHaroun\PaymobHmac\PaymobHmac;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects any Paymob callback whose signature does not match, and hands the
 * verified callback to the route as the `paymob_callback` request attribute.
 *
 * Works for all four callbacks: Transaction Processed and Card Token and
 * Subscription (POST), and Transaction Response (GET).
 */
final class VerifyPaymobHmac
{
    public function __construct(
        private readonly PaymobHmac $verifier,
        private readonly int $failureStatus = 401,
        private readonly string $signatureParameter = 'hmac',
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $callback = Callback::fromRequest($request, $this->verifier, $this->signatureParameter);

        if (! $callback->verified) {
            return new JsonResponse(['message' => 'Invalid Paymob signature.'], $this->failureStatus);
        }

        $request->attributes->set('paymob_callback', $callback);

        return $next($request);
    }
}
