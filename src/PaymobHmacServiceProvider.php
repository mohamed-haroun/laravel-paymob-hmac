<?php

declare(strict_types=1);

namespace MohamedHaroun\PaymobHmac;

use Illuminate\Support\ServiceProvider;

final class PaymobHmacServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/paymob-hmac.php', 'paymob-hmac');

        $this->app->singleton(PaymobHmac::class, fn () => new PaymobHmac(
            (string) config('paymob-hmac.secret')
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/paymob-hmac.php' => config_path('paymob-hmac.php'),
        ], 'paymob-hmac-config');
    }
}
