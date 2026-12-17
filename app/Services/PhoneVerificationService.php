<?php

namespace App\Services;

use App\Exceptions\PhoneVerificationException;
use App\Models\PhoneVerification;
use App\Services\Sms\SmsDeliveryException;
use App\Services\Sms\SmsProvider;
use Illuminate\Support\Facades\Log;

/**
 * Генерация, отправка и проверка 4-значных SMS-кодов (раньше это делала 1С).
 */
class PhoneVerificationService
{
    public function __construct(protected SmsProvider $sms)
    {
    }

    /**
     * Создаёт код для номера и отправляет его SMS.
     *
     * @param array|null $payload данные регистрации, которые нужно сохранить до подтверждения
     */
    public function send(string $phone, string $purpose, ?array $payload = null): PhoneVerification
    {
        $cooldown = (int) config('sms.resend_cooldown_seconds');
        $last = PhoneVerification::where('phone', $phone)->latest('id')->first();
        if ($last && $cooldown > 0) {
            $wait = $cooldown - $last->created_at->diffInSeconds(now());
            if ($wait > 0) {
                throw PhoneVerificationException::tooManyRequests((int) ceil($wait));
            }
        }

        // Новый код делает прежние недействительными.
        PhoneVerification::where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        $code = $this->generateCode();
        $verification = PhoneVerification::create([
            'phone'      => $phone,
            'purpose'    => $purpose,
            'code_hash'  => $this->hash($code),
            'payload'    => $payload,
            'expires_at' => now()->addMinutes((int) config('sms.code_ttl_minutes')),
        ]);

        try {
            $this->sms->send($phone, "Ваш код подтверждения World Class: {$code}");
        } catch (SmsDeliveryException $e) {
            Log::error('SMS delivery failed', ['phone' => $phone, 'error' => $e->getMessage()]);
            $verification->delete();
            throw PhoneVerificationException::deliveryFailed();
        }

        return $verification;
    }

    /**
     * Проверяет код. При успехе помечает запись использованной и возвращает её.
     *
     * @throws PhoneVerificationException
     */
    public function verify(string $phone, string $code): PhoneVerification
    {
        $verification = PhoneVerification::where('phone', $phone)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (!$verification) {
            throw PhoneVerificationException::expired();
        }

        if ($verification->attempts >= (int) config('sms.max_attempts')) {
            $verification->update(['consumed_at' => now()]);
            throw PhoneVerificationException::attemptsExceeded();
        }

        $verification->increment('attempts');

        if (!hash_equals($verification->code_hash, $this->hash($code))) {
            throw PhoneVerificationException::invalid();
        }

        $verification->update(['consumed_at' => now()]);

        return $verification;
    }

    protected function generateCode(): string
    {
        $fixed = config('sms.fixed_code');
        if ($fixed !== null && $fixed !== '') {
            return str_pad((string) $fixed, 4, '0', STR_PAD_LEFT);
        }

        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    protected function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
