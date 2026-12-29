<?php

namespace App\Http\Controllers;

use App\Jobs\SendPushNotification;
use App\Models\Club;
use App\Models\Notification;
use App\Models\User;
use App\Services\Push\FcmClient;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use TCG\Voyager\Http\Controllers\VoyagerBaseController;

/**
 * BREAD "Уведомления": создание = сохранение + пуш через Firebase.
 * Аудитория: всем / клубу / выбранным пользователям.
 * Редактирование меняет только текст (в ленте приложения) и пуш повторно не шлёт.
 */
class VoyagerNotificationController extends VoyagerBaseController
{
    public const MAX_SELECTED_USERS = 1000;

    /** Список: подгружаем клубы и число выбранных получателей одним запросом, без N+1. */
    public function index(Request $request)
    {
        $view = parent::index($request);

        if (! $view instanceof View) {
            return $view;
        }

        $content = $view->getData()['dataTypeContent'] ?? null;
        $items = $content instanceof AbstractPaginator ? $content->getCollection() : $content;
        $counts = collect();

        if ($items instanceof Collection && $items->isNotEmpty()) {
            $items->loadMissing('club');
            $counts = DB::table('notification_user')
                ->whereIn('notification_id', $items->pluck('id'))
                ->selectRaw('notification_id, count(*) as total')
                ->groupBy('notification_id')
                ->pluck('total', 'notification_id');
        }

        return $view->with('recipientCounts', $counts);
    }

    public function create(Request $request)
    {
        return parent::create($request)->with('clubs', $this->clubs());
    }

    public function edit(Request $request, $id)
    {
        return parent::edit($request, $id)->with('clubs', $this->clubs());
    }

    public function store(Request $request)
    {
        $this->requirePermission('add_notifications');

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:1000',
            'audience' => ['required', Rule::in(Notification::audiences())],
            'club_id' => ['required_if:audience,'.Notification::AUDIENCE_CLUB, 'nullable', 'exists:clubs,id'],
            'user_ids' => ['required_if:audience,'.Notification::AUDIENCE_USERS, 'nullable', 'array', 'max:'.self::MAX_SELECTED_USERS],
            'user_ids.*' => 'integer',
        ]);

        $audience = $data['audience'];
        $userIds = [];

        if ($audience === Notification::AUDIENCE_USERS) {
            // Одним запросом, а не exists:users,id на каждый элемент.
            $userIds = User::whereIn('id', $data['user_ids'])->pluck('id')->all();
            if ($userIds === []) {
                throw ValidationException::withMessages(['user_ids' => 'Выберите хотя бы одного существующего пользователя.']);
            }
        }

        $notification = DB::transaction(function () use ($data, $audience, $userIds) {
            $notification = Notification::create([
                'title' => $data['title'],
                'body' => $data['body'],
                'audience' => $audience,
                'club_id' => $audience === Notification::AUDIENCE_CLUB ? $data['club_id'] : null,
                'status' => Notification::STATUS_PENDING,
            ]);

            if ($userIds !== []) {
                $notification->recipients()->sync($userIds);
            }

            SendPushNotification::dispatch($notification->id)->afterCommit();

            return $notification;
        });

        $configured = app(FcmClient::class)->isConfigured();

        return redirect()->route('voyager.notifications.index')->with([
            'message' => $configured
                ? 'Уведомление создано и поставлено в очередь на отправку'
                : 'Уведомление сохранено, но Firebase не настроен (FIREBASE_CREDENTIALS) — пуш не отправлен',
            'alert-type' => $configured ? 'success' : 'warning',
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->requirePermission('edit_notifications');

        $notification = Notification::findOrFail($id);

        $notification->update($request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:1000',
        ]));

        return redirect()->route('voyager.notifications.index')->with([
            'message' => 'Уведомление обновлено (повторно пуш не отправляется)',
            'alert-type' => 'success',
        ]);
    }

    /** Поиск пользователей для select2: по ФИО, телефону или email, постранично. */
    public function searchUsers(Request $request): JsonResponse
    {
        abort_unless(
            Auth::user()?->hasPermission('add_notifications'),
            403
        );

        $term = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = preg_replace('/\D+/', '', $term);

        $users = User::query()
            ->select(['id', 'name', 'phone', 'email'])
            ->when($term !== '', function ($query) use ($like, $digits) {
                $query->where(function ($w) use ($like, $digits) {
                    $w->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);

                    if (strlen($digits) >= 3) {
                        $w->orWhere('phone', 'like', "%{$digits}%");
                    }
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate(20);

        return response()->json([
            'results' => $users->getCollection()->map(fn (User $u) => [
                'id' => $u->id,
                'text' => trim($u->name.' · '.($u->phone ?: $u->email)),
            ])->values(),
            'pagination' => ['more' => $users->hasMorePages()],
        ]);
    }

    private function clubs()
    {
        return Club::orderBy('name')->get(['id', 'name']);
    }

    private function requirePermission(string $permission): void
    {
        abort_unless(Auth::user()?->hasPermission($permission), 403);
    }
}
