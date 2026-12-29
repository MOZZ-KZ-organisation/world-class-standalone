<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin \App\Models\User */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fullName = $this->composeFullName() ?: (string) $this->name;

        return [
            'full_name' => $fullName,
            'phone'     => $this->phone,
            'email'     => $this->email,
            'photo'     => $this->avatarUrl(),
            'club_id'   => $this->club_id,
            'club'      => optional($this->club)->name,
            // Поля профиля, которые раньше целиком жили в 1С, а теперь хранятся и редактируются у нас.
            'uid'         => $this->uid,
            'first_name'  => $this->first_name,
            'last_name'   => $this->last_name,
            'second_name' => $this->second_name,
            'birthdate'   => $this->birthdate?->toDateString(),
        ];
    }

    private function avatarUrl(): ?string
    {
        $avatar = $this->avatar;
        if (empty($avatar)) {
            return null;
        }
        if (filter_var($avatar, FILTER_VALIDATE_URL)) {
            return $avatar;
        }

        return url(Storage::disk(config('voyager.storage.disk', 'public'))->url($avatar));
    }
}
