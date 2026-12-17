<?php

namespace App\Services\Sms;

interface SmsProvider
{
    /**
     * Отправляет SMS. Номер в формате +7XXXXXXXXXX.
     *
     * @throws SmsDeliveryException если провайдер не смог принять сообщение
     */
    public function send(string $phone, string $message): void;
}
