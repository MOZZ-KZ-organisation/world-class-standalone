<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Membership */
class MembershipDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'membership_uid'    => $this->membership_uid,
            'gym_uid'           => optional($this->club)->uid,
            'name'              => $this->name,
            'shortDescription'  => $this->short_description,
            'description'       => $this->description,
            'paymentType'       => $this->payment_type,
            'serviceQuantity'   => $this->service_quantity,
            'freezing'          => $this->freezing,
            'price'             => $this->price,
            'duration'          => $this->duration,
            'amount'            => $this->amount,
            'tagList'           => $this->tag_list_data,
            'available'         => (bool) $this->available,
            'paymentSchedule'   => $this->payment_schedule_data,
        ];
    }
}
