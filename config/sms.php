<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Коды подтверждения по SMS
    |--------------------------------------------------------------------------
    | Раньше SMS и проверку кода делала 1С (signIn / confirmPhone). Теперь код
    | генерируем и проверяем сами, а отправку делегируем SMS-провайдеру
    | (App\Services\Sms\SmsProvider) — сейчас это заглушка Казинфотех.
    */

    'code_ttl_minutes'        => (int) env('SMS_CODE_TTL_MINUTES', 5),
    'resend_cooldown_seconds' => (int) env('SMS_RESEND_COOLDOWN_SECONDS', 60),
    'max_attempts'            => (int) env('SMS_MAX_ATTEMPTS', 5),

    /*
    | Фиксированный код для тестового стенда / ревью магазинов приложений.
    | Если задан — ВСЕ коды равны ему. На боевом окружении оставляйте пустым!
    */
    'fixed_code' => env('SMS_FIXED_CODE'),

    /*
    | Реализация провайдера. Пока доступна только заглушка 'kazinfoteh'.
    */
    'driver' => env('SMS_DRIVER', 'kazinfoteh'),

    'kazinfoteh' => [
        // Данные для реальной интеграции (пока не используются заглушкой).
        'base_url' => env('KAZINFOTEH_BASE_URL'),
        'login'    => env('KAZINFOTEH_LOGIN'),
        'password' => env('KAZINFOTEH_PASSWORD'),
        'sender'   => env('KAZINFOTEH_SENDER', 'WorldClass'),
        // Заглушка пишет текст SMS (с кодом) в лог — удобно на стенде. Для реального API выключить.
        'log_messages' => (bool) env('KAZINFOTEH_LOG_MESSAGES', true),
    ],
];
