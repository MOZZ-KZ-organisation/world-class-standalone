<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * ЗАГЛУШКА SMS-провайдера «Казинфотех».
 *
 * Реальная интеграция пока не реализована: метод send() ничего не отправляет,
 * а только (опционально) пишет сообщение в лог. Чтобы подключить настоящий API,
 * достаточно заменить тело send() (креды уже вынесены в config/sms.php →
 * 'kazinfoteh') — остальной код работает через интерфейс SmsProvider и менять
 * его не придётся.
 *
 * На стенде без реального провайдера можно задать SMS_FIXED_CODE, тогда все
 * коды равны этому значению и SMS не нужна для входа.
 */
class KazinfotehSmsProvider implements SmsProvider
{
    public function send(string $phone, string $message): void
    {
        // TODO(Казинфотех): HTTP-запрос к API провайдера.
        //   Параметры: config('sms.kazinfoteh.base_url' | 'login' | 'password' | 'sender').
        //   При ошибке провайдера бросать SmsDeliveryException — тогда API ответит клиенту 502.

        if (config('sms.kazinfoteh.log_messages')) {
            Log::info('[SMS stub: Kazinfoteh] сообщение НЕ отправлено, только лог', [
                'phone'   => $phone,
                'message' => $message,
            ]);
        }
    }
}
