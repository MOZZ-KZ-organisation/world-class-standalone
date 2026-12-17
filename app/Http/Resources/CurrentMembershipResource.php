<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserMembership */
class CurrentMembershipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->effectiveStatus();

        return [
            'id'             => $this->uid,
            'name'           => $this->name,
            'status'         => $status,
            'payment_status' => $this->payment_status,
            'start_date'     => $this->start_date->format('d.m.Y'),
            'end_date'       => $this->end_date->format('d.m.Y'),
            'visits'         => $this->visits,
            'freeze_days'    => $this->freeze_days,
            // Заморозку можно оформить, только если карта действует и остались дни.
            'can_freeze'     => $this->can_freeze
                && $status === \App\Models\UserMembership::STATUS_ACTIVE
                && $this->freeze_days > 0,
            'gym'            => optional($this->club)->name,
            'gym_uid'        => optional($this->club)->uid,
            // Локальный id клуба — чтобы фронт мог сразу передать его как club_id в /api/schedules.
            'club_id'        => $this->club_id,
            'owner'          => [
                'name' => $this->owner_name,
            ],
        ];
    }
}
