<?php

namespace App\Http\Controllers;

use App\Http\Resources\NewsResource;
use App\Models\News;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NewsController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::guard('sanctum')->user();
        $query = News::with('images')->latest('created_at');

        // Новости своего клуба + общие для всех клубов (club_id = null).
        // Если пользователь неизвестен (нет токена) или у него ещё не
        // выбран клуб — показываем только общие новости.
        if ($user && $user->club_id) {
            $query->where(function ($q) use ($user) {
                $q->where('club_id', $user->club_id)->orWhereNull('club_id');
            });
        } else {
            $query->whereNull('club_id');
        }

        if ($request->boolean('has_video')) {
            $query->where('has_video', true);
        }
        if ($request->filled('tag')) {
            $query->whereJsonContains('tags', $request->tag);
        }
        return NewsResource::collection($query->get());
    }

    public function show(News $news)
    {
        $news->increment('views');
        return new NewsResource($news->load('images'));
    }
}