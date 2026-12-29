<?php

namespace App\Providers;

use App\Services\Sms\KazinfotehSmsProvider;
use App\Services\Sms\SmsProvider;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsProvider::class, function ($app) {
            return match (config('sms.driver')) {
                'kazinfoteh' => $app->make(KazinfotehSmsProvider::class),
                default      => throw new InvalidArgumentException(
                    'Неизвестный SMS-драйвер: ' . config('sms.driver')
                ),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \TCG\Voyager\Facades\Voyager::addFormField(\App\FormFields\ForeignSelectFormField::class);
    }
}
