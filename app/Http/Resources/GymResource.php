<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Club */
class GymResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'uid'           => $this->uid,
            'name'          => $this->name,
            'address'       => $this->address,
            'photo'         => $this->photo_url,
            'phone'         => $this->phone,
            'weekdays_time' => $this->weekdays_time,
            'holidays_time' => $this->holidays_time,
            'coords'        => $this->coords,
        ];
    }
}
