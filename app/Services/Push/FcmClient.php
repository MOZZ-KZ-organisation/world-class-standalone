<?php

namespace App\Services\Push;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Минимальный клиент Firebase Cloud Messaging HTTP v1 без сторонних SDK:
 * OAuth-токен получаем по ключу сервисного аккаунта (JWT, RS256) и
 * шлём сообщения параллельными запросами пачками.
 */
class FcmClient
{
    public const RESULT_OK = 'ok';
    public const RESULT_INVALID_TOKEN = 'invalid'; // токен мёртв — его надо удалить
    public const RESULT_ERROR = 'error';           // временная/прочая ошибка

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const TOKEN_CACHE_KEY = 'fcm_access_token';

    public function isConfigured(): bool
    {
        try {
            $this->credentials();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  string[]  $tokens
     * @param  array<string,string>  $data  значения должны быть строками (требование FCM)
     * @return array<string,string> token => RESULT_*
     */
    public function sendBatch(array $tokens, string $title, string $body, array $data = []): array
    {
        if ($tokens === []) {
            return [];
        }

        $projectId = $this->projectId();
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $accessToken = $this->accessToken();
        $tokens = array_values($tokens);

        $responses = Http::pool(function (Pool $pool) use ($tokens, $url, $title, $body, $data, $accessToken) {
            $requests = [];
            foreach ($tokens as $i => $token) {
                // Pool создаёт новые запросы: заголовки и таймаут задаём на каждом.
                $requests[] = $pool->as((string) $i)->withToken($accessToken)->timeout(15)->asJson()->post($url, ['message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => (object) $data,
                    'android' => ['priority' => 'HIGH'],
                ]]);
            }

            return $requests;
        });

        $results = [];
        foreach ($tokens as $i => $token) {
            $response = $responses[(string) $i] ?? null;
            $results[$token] = $this->classify($response);
        }

        return $results;
    }

    private function classify(mixed $response): string
    {
        if ($response instanceof ConnectionException || ! $response instanceof Response) {
            return self::RESULT_ERROR;
        }

        if ($response->successful()) {
            return self::RESULT_OK;
        }

        if ($response->status() === 401) {
            // Токен доступа протух раньше срока — следующий батч получит новый.
            Cache::forget(self::TOKEN_CACHE_KEY);
        }

        $errorCode = collect($response->json('error.details', []))->pluck('errorCode')->filter()->first();
        $message = (string) $response->json('error.message', '');

        $dead = $response->status() === 404
            || $errorCode === 'UNREGISTERED'
            || ($response->status() === 400 && stripos($message, 'registration token') !== false);

        if (! $dead) {
            Log::warning('FCM send failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
        }

        return $dead ? self::RESULT_INVALID_TOKEN : self::RESULT_ERROR;
    }

    private function accessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if ($cached) {
            return $cached;
        }

        $creds = $this->credentials();
        $now = time();
        $tokenUri = $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        $segments = [
            $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->b64(json_encode([
                'iss' => $creds['client_email'],
                'scope' => self::SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        $signingInput = implode('.', $segments);

        if (! openssl_sign($signingInput, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('FCM: не удалось подписать JWT ключом сервисного аккаунта.');
        }

        $response = Http::asForm()->timeout(15)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $signingInput.'.'.$this->b64($signature),
        ]);

        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException('FCM: не удалось получить токен доступа: '.mb_substr($response->body(), 0, 300));
        }

        $token = $response->json('access_token');
        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }

    private function projectId(): string
    {
        return config('services.fcm.project_id') ?: ($this->credentials()['project_id'] ?? throw new RuntimeException('FCM: не задан project_id.'));
    }

    /** @return array{client_email:string,private_key:string,project_id?:string,token_uri?:string} */
    private function credentials(): array
    {
        $path = config('services.fcm.credentials');
        if (! $path) {
            throw new RuntimeException('FCM: не задан FIREBASE_CREDENTIALS.');
        }
        if (! str_starts_with($path, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            $path = base_path($path);
        }
        if (! is_file($path)) {
            throw new RuntimeException("FCM: файл ключа не найден: {$path}");
        }

        $creds = json_decode((string) file_get_contents($path), true);
        if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            throw new RuntimeException('FCM: файл ключа повреждён или это не ключ сервисного аккаунта.');
        }

        return $creds;
    }

    private function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
