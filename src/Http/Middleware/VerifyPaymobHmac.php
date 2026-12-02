<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use MohamedHaroun\PaymobHmac\PaymobHmac;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects Paymob callbacks whose `hmac` query parameter does not match.
 * Use on the route that receives the "Transaction Processed" POST callback.
 */
final class VerifyPaymobHmac
{
    public function __construct(private readonly PaymobHmac $verifier)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $obj = $request->json('obj');

        if (! is_array($obj) || ! $this->verifier->verify($obj, $request->query('hmac'))) {
            abort(401, 'Invalid Paymob signature.');
        }

        return $next($request);
    }
}
