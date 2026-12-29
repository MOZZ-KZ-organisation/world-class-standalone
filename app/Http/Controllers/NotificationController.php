<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index()
    {
        $user = Auth::guard('sanctum')->user();
        $query = Notification::visibleTo($user)->latest('created_at');

        $notifications = $query->get();
        return NotificationResource::collection($notifications);
    }
}