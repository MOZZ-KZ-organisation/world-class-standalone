<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Приложение русскоязычное: сообщения API (валидация и т.п.) всегда на русском, независимо от APP_LOCALE. */
class SetRussianLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale('ru');

        return $next($request);
    }
}
