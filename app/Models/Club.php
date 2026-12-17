<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Club extends Model
{
    protected $fillable = [
        'uid',
        'name',
        'address',
        'icon',
        'phone',
        'weekdays_time',
        'holidays_time',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected $casts = [
        'latitude'  => 'float',
        'longitude' => 'float',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // uid — публичный идентификатор клуба в API (раньше его присылала 1С).
        static::creating(function (Club $club) {
            if (empty($club->uid)) {
                $club->uid = (string) Str::uuid();
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Координаты в том же формате, в котором их отдавала 1С: {latitude, longitude}. */
    public function getCoordsAttribute(): ?array
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return ['latitude' => $this->latitude, 'longitude' => $this->longitude];
    }

    /** Абсолютная ссылка на фото клуба (icon может быть внешним URL или файлом на диске public). */
    public function getPhotoUrlAttribute(): ?string
    {
        if (empty($this->icon)) {
            return null;
        }

        if (filter_var($this->icon, FILTER_VALIDATE_URL)) {
            return $this->icon;
        }

        return url(Storage::disk(config('voyager.storage.disk', 'public'))->url($this->icon));
    }

    public function clients()
    {
        return $this->hasMany(User::class);
    }

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function lockerPriceDocuments()
    {
        return $this->hasMany(LockerPriceDocument::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'club_user', 'club_id', 'user_id')
            ->withPivot(['full_name', 'phone'])
            ->withTimestamps();
    }
}
