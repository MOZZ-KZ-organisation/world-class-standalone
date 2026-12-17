<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_CLUB = 'club';
    public const AUDIENCE_USERS = 'users';

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'club_id',
        'audience',
        'title',
        'body',
        'status',
        'sent_at',
        'devices_count',
        'success_count',
        'failure_count',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public static function audiences(): array
    {
        return [self::AUDIENCE_ALL, self::AUDIENCE_CLUB, self::AUDIENCE_USERS];
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    /** Выбранные получатели (только для audience = users). */
    public function recipients()
    {
        return $this->belongsToMany(User::class, 'notification_user');
    }

    /** Уведомления, которые должен видеть пользователь в ленте приложения. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('audience', self::AUDIENCE_ALL);

            if ($user) {
                if ($user->club_id) {
                    $q->orWhere(fn (Builder $c) => $c
                        ->where('audience', self::AUDIENCE_CLUB)
                        ->where('club_id', $user->club_id));
                }

                $q->orWhereHas('recipients', fn (Builder $r) => $r->whereKey($user->id));
            }
        });
    }
}
