<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PushService
{
    /** Размер пачки: токены читаются из БД и уходят в FCM по столько за раз. */
    public const CHUNK = 200;

    public function __construct(private FcmClient $fcm)
    {
    }

    /**
     * Токены устройств получателей. Без загрузки пользователей в память:
     * получатели выбираются подзапросом по user_id.
     */
    public function tokensQuery(Notification $notification): Builder
    {
        $query = DeviceToken::query();

        return match ($notification->audience) {
            Notification::AUDIENCE_CLUB => $query->whereIn(
                'user_id',
                User::query()->select('id')->where('club_id', $notification->club_id)
            ),
            Notification::AUDIENCE_USERS => $query->whereIn(
                'user_id',
                DB::table('notification_user')->select('user_id')->where('notification_id', $notification->id)
            ),
            default => $query,
        };
    }

    /** @return array{devices:int,success:int,failure:int} */
    public function send(Notification $notification): array
    {
        $stats = ['devices' => 0, 'success' => 0, 'failure' => 0];

        $this->tokensQuery($notification)->chunkById(self::CHUNK, function ($chunk) use ($notification, &$stats) {
            $tokens = $chunk->pluck('token')->all();

            $results = $this->fcm->sendBatch($tokens, $notification->title, $notification->body, [
                'notification_id' => (string) $notification->id,
                'type' => 'admin',
            ]);

            $dead = [];
            foreach ($results as $token => $result) {
                $stats['devices']++;
                if ($result === FcmClient::RESULT_OK) {
                    $stats['success']++;
                    continue;
                }
                $stats['failure']++;
                if ($result === FcmClient::RESULT_INVALID_TOKEN) {
                    $dead[] = $token;
                }
            }

            if ($dead !== []) {
                DeviceToken::whereIn('token', $dead)->delete();
            }
        });

        return $stats;
    }
}
