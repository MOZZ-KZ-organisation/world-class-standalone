<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Ошибка шага подтверждения телефона. Несёт HTTP-статус и текст для клиента
 * и сама превращается в JSON-ответ.
 */
class PhoneVerificationException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public static function tooManyRequests(int $retryAfter): self
    {
        return new self('Код уже отправлен. Повторите запрос позже.', 429, $retryAfter);
    }

    public static function expired(): self
    {
        return new self('Код устарел, запросите новый', 422);
    }

    public static function invalid(): self
    {
        // 403 — как раньше, когда 1С отклоняла неверный код.
        return new self('Неверный код', 403);
    }

    public static function attemptsExceeded(): self
    {
        return new self('Слишком много попыток, запросите новый код', 429);
    }

    public static function deliveryFailed(): self
    {
        return new self('Не удалось отправить SMS. Попробуйте позже.', 502);
    }

    public function render()
    {
        $body = ['message' => $this->getMessage()];
        $headers = [];
        if ($this->retryAfter !== null) {
            $body['retry_after'] = $this->retryAfter;
            $headers['Retry-After'] = $this->retryAfter;
        }

        return response()->json($body, $this->status, $headers);
    }
}
