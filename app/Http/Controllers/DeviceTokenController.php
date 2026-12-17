<?php

namespace App\Http\Controllers;

use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    /** Мобильное приложение регистрирует FCM-токен устройства (после логина и при его обновлении). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|string|max:255',
            'platform' => 'nullable|in:ios,android',
        ]);

        DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'] ?? null,
                'last_used_at' => now(),
            ]
        );

        return response()->json(['status' => 'ok']);
    }

    /** Вызывать при выходе из аккаунта, чтобы пуши не приходили на это устройство. */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => 'required|string|max:255']);

        DeviceToken::where('token', $data['token'])
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['status' => 'ok']);
    }
}
