<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Тариф (прайс-лист) абонемента клуба. Управляется из админки.
 *
 * tag_list и payment_schedule хранятся как JSON. Для админки (текстовые поля)
 * атрибуты отдают/принимают JSON-строку; для API используйте tag_list_data /
 * payment_schedule_data — они возвращают готовые массивы.
 */
class Membership extends Model
{
    protected $fillable = [
        'membership_uid',
        'club_id',
        'name',
        'short_description',
        'description',
        'payment_type',
        'service_quantity',
        'freezing',
        'price',
        'duration',
        'amount',
        'tag_list',
        'available',
        'payment_schedule',
    ];

    protected $casts = [
        'available' => 'boolean',
    ];

    public const PAYMENT_TYPES = [
        'prepayment'  => 'Предоплата',
        'installment' => 'Рассрочка',
    ];

    protected static function booted(): void
    {
        static::creating(function (Membership $m) {
            if (empty($m->membership_uid)) {
                $m->membership_uid = (string) Str::uuid();
            }
        });

        static::saving(function (Membership $m) {
            if ($m->amount === null || $m->amount === '') {
                $m->amount = $m->price ?? 0;
            }
            if ($m->price === null || $m->price === '') {
                $m->price = 0;
            }
        });
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function userMemberships()
    {
        return $this->hasMany(UserMembership::class);
    }

    // ---- JSON-поля -------------------------------------------------------

    public function getTagListAttribute($value): ?string
    {
        return $value;
    }

    public function setTagListAttribute($value): void
    {
        $this->attributes['tag_list'] = self::encodeJson($value, 'tag_list');
    }

    public function getPaymentScheduleAttribute($value): ?string
    {
        return $value;
    }

    public function setPaymentScheduleAttribute($value): void
    {
        $this->attributes['payment_schedule'] = self::encodeJson($value, 'payment_schedule');
    }

    public function getTagListDataAttribute(): array
    {
        return self::decodeJson($this->attributes['tag_list'] ?? null);
    }

    public function getPaymentScheduleDataAttribute(): array
    {
        return self::decodeJson($this->attributes['payment_schedule'] ?? null);
    }

    private static function decodeJson(?string $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function encodeJson($value, string $field): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        $decoded = json_decode((string) $value, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw ValidationException::withMessages([
                $field => 'Поле должно содержать корректный JSON-массив.',
            ]);
        }

        return json_encode($decoded, JSON_UNESCAPED_UNICODE);
    }
}
