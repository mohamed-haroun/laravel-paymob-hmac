<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use MohamedHaroun\PaymobHmac\Client\PaymobClient;
use MohamedHaroun\PaymobHmac\Http\Middleware\VerifyPaymobHmac;

final class PaymobHmacServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/paymob-hmac.php', 'paymob-hmac');

        $this->app->singleton(PaymobHmac::class, fn ($app) => new PaymobHmac(
            (string) $app['config']->get('paymob-hmac.secret', '')
        ));

        $this->app->singleton(PaymobClient::class, fn ($app) => new PaymobClient(
            $app->bound(Factory::class) ? $app->make(Factory::class) : new Factory(),
            (array) $app['config']->get('paymob-hmac.api', []),
        ));

        $this->app->bind(VerifyPaymobHmac::class, fn ($app) => new VerifyPaymobHmac(
            $app->make(PaymobHmac::class),
            (int) $app['config']->get('paymob-hmac.failure_status', 401),
            (string) $app['config']->get('paymob-hmac.signature_parameter', 'hmac'),
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/paymob-hmac.php' => config_path('paymob-hmac.php'),
        ], 'paymob-hmac-config');
    }
}
