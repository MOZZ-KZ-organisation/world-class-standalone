<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class InstructorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'club_id'     => $this->club_id,
            'name'        => $this->name,
            // Должность тренера, например "Медицинская сестра по косметологии"
            'position'    => $this->position,
            'photo'       => url(Storage::url($this->photo)),
            // "Об инструкторе" на детальном экране
            'description' => $this->description,
            'is_favorite' => $this->when(
                $request->user() !== null,
                fn () => $this->favoritedBy->contains($request->user()->id)
            ),
        ];
    }
}