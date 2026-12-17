<?php

namespace App\Http\Controllers;

use App\Http\Resources\GymResource;
use App\Models\Club;

class GymController extends Controller
{
    public function gymList()
    {
        return GymResource::collection(Club::active()->orderBy('name')->get());
    }
}
