<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends \TCG\Voyager\Models\User
{
    use HasFactory, Notifiable, HasApiTokens;

    protected $fillable = [
        'uid',
        'club_id',
        'role_id',
        'name',
        'last_name',
        'first_name',
        'second_name',
        'birthdate',
        'email',
        'phone',
        'avatar',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'birthdate'         => 'date',
            'password'          => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->uid)) {
                $user->uid = (string) Str::uuid();
            }
            if (empty($user->role_id)) {
                $user->role_id = \TCG\Voyager\Models\Role::where('name', 'user')->value('id');
            }
            // Клиент входит по SMS-коду, пароль ему не нужен, но колонка NOT NULL.
            if (empty($user->password)) {
                $user->password = Str::random(32);
            }
        });

        // Полное ФИО (users.name) всегда собирается из частей, если их меняли.
        static::saving(function (User $user) {
            $nameParts = ['last_name', 'first_name', 'second_name'];
            $partsChanged = collect($nameParts)->contains(fn ($p) => $user->isDirty($p));
            if ($partsChanged || empty($user->name)) {
                $full = $user->composeFullName();
                if ($full !== '') {
                    $user->name = $full;
                }
            }
        });
    }

    /** Приводит телефон к виду +7XXXXXXXXXX (как хранился раньше). */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7' . substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            $digits = '7' . $digits;
        }

        return '+' . $digits;
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = self::normalizePhone($value);
    }

    public function composeFullName(): string
    {
        return trim(implode(' ', array_filter([
            $this->last_name,
            $this->first_name,
            $this->second_name,
        ])));
    }

    /**
     * Разбирает «Имя Фамилия [Отчество]» (так присылает форма регистрации) на части.
     *
     * @return array{first_name: ?string, last_name: ?string, second_name: ?string}
     */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        return [
            'first_name'  => $parts[0] ?? null,
            'last_name'   => $parts[1] ?? null,
            'second_name' => isset($parts[2]) ? implode(' ', array_slice($parts, 2)) : null,
        ];
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function userMemberships()
    {
        return $this->hasMany(UserMembership::class);
    }
}
