<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Клубная карта клиента (раньше membershipList из 1С).
 */
class UserMembership extends Model
{
    public const STATUS_ACTIVE   = 'active';
    public const STATUS_FROZEN   = 'frozen';
    public const STATUS_EXPIRED  = 'expired';
    public const STATUS_CANCELED = 'canceled';

    public const STATUSES = [
        self::STATUS_ACTIVE   => 'Активна',
        self::STATUS_FROZEN   => 'Заморожена',
        self::STATUS_EXPIRED  => 'Истекла',
        self::STATUS_CANCELED => 'Отменена',
    ];

    public const PAYMENT_STATUSES = [
        'paid'    => 'Оплачена',
        'partial' => 'Оплачена частично',
        'unpaid'  => 'Не оплачена',
    ];

    protected $fillable = [
        'uid',
        'user_id',
        'membership_id',
        'club_id',
        'name',
        'status',
        'payment_status',
        'start_date',
        'end_date',
        'visits',
        'freeze_days',
        'can_freeze',
        'owner_name',
    ];

    protected $casts = [
        'start_date'  => 'date',
        'end_date'    => 'date',
        'visits'      => 'integer',
        'freeze_days' => 'integer',
        'can_freeze'  => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (UserMembership $card) {
            if (empty($card->uid)) {
                $card->uid = (string) Str::uuid();
            }

            // Выдача карты по тарифу: недостающие поля берём из тарифа.
            $plan = $card->membership_id ? Membership::find($card->membership_id) : null;
            if ($plan) {
                $card->name        = $card->name ?: $plan->name;
                $card->club_id     = $card->club_id ?: $plan->club_id;
                $card->visits      = $card->visits ?? $plan->service_quantity;
                $card->freeze_days = $card->freeze_days ?: ($plan->freezing ?? 0);
                if (empty($card->start_date)) {
                    $card->start_date = Carbon::today();
                }
                if (empty($card->end_date) && $plan->duration) {
                    $card->end_date = Carbon::parse($card->start_date)->addDays($plan->duration);
                }
            }
            if (empty($card->owner_name) && $card->user_id) {
                $card->owner_name = User::whereKey($card->user_id)->value('name');
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function membership()
    {
        return $this->belongsTo(Membership::class);
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function freezes()
    {
        return $this->hasMany(MembershipFreeze::class);
    }

    /** Идёт ли заморозка прямо сейчас (по датам, без планировщика). */
    public function currentFreeze(?Carbon $on = null): ?MembershipFreeze
    {
        $on = ($on ?? Carbon::today())->toDateString();

        return $this->freezes
            ->first(fn (MembershipFreeze $f) => $f->start_date->toDateString() <= $on
                && $f->end_date->toDateString() >= $on);
    }

    /** Статус для клиента: заморозка по датам имеет приоритет, затем срок действия. */
    public function effectiveStatus(): string
    {
        if (in_array($this->status, [self::STATUS_CANCELED, self::STATUS_EXPIRED], true)) {
            return $this->status;
        }
        if ($this->currentFreeze()) {
            return self::STATUS_FROZEN;
        }
        if ($this->end_date && $this->end_date->lt(Carbon::today())) {
            return self::STATUS_EXPIRED;
        }

        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->effectiveStatus() === self::STATUS_ACTIVE;
    }
}
