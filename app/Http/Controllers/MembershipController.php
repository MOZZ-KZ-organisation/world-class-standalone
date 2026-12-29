<?php

namespace App\Http\Controllers;

use App\Http\Requests\FreezeMembershipRequest;
use App\Http\Resources\CurrentMembershipResource;
use App\Http\Resources\MembershipDetailsResource;
use App\Http\Resources\MembershipResource;
use App\Models\Club;
use App\Models\Membership;
use App\Services\MembershipFreezeService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class MembershipController extends Controller
{
    /**
     * Прайс-лист абонементов. Фильтр: gym_id (uid клуба, как раньше) либо club_id (локальный id).
     */
    public function index(Request $request)
    {
        $query = Membership::with('club')->orderBy('id');

        if ($request->filled('gym_id')) {
            $clubId = Club::where('uid', $request->input('gym_id'))->value('id');
            $query->where('club_id', $clubId ?? 0);
        } elseif ($request->filled('club_id')) {
            $query->where('club_id', $request->input('club_id'));
        }

        return MembershipResource::collection($query->get());
    }

    public function detail(Request $request)
    {
        $membership = Membership::with('club')
            ->where('membership_uid', $request->membership_uid)
            ->first();
        if (!$membership) {
            return response()->json(['message' => 'Membership not found'], 404);
        }
        return new MembershipDetailsResource($membership);
    }

    /** Текущая клубная карта пользователя: активная, иначе с самым поздним сроком. */
    public function currentMembership(Request $request)
    {
        $cards = $request->user()->userMemberships()->with(['club', 'freezes'])->get();

        $current = $cards->first(fn ($card) => $card->isActive())
            ?? $cards->sortByDesc('end_date')->first();

        if (!$current) {
            return response()->json([
                'message' => 'Клубные карты не найдены'
            ], 404);
        }
        return new CurrentMembershipResource($current);
    }

    /** Все клубные карты пользователя. */
    public function myMemberships(Request $request)
    {
        $cards = $request->user()->userMemberships()
            ->with(['club', 'freezes'])
            ->orderByDesc('end_date')
            ->get();

        return CurrentMembershipResource::collection($cards);
    }

    public function freeze(FreezeMembershipRequest $request, MembershipFreezeService $freezeService)
    {
        $card = $request->user()->userMemberships()->where('uid', $request->uid)->first();
        if (!$card) {
            return response()->json(['message' => 'Клубная карта не найдена'], 404);
        }

        $freeze = $freezeService->freeze(
            $card,
            Carbon::parse($request->start_date),
            Carbon::parse($request->end_date)
        );

        return response()->json([
            'message' => 'Заморозка успешно оформлена',
            'data' => [
                'start_date' => $freeze->start_date->format('d.m.Y'),
                'end_date'   => $freeze->end_date->format('d.m.Y'),
                'remaining_days' => $card->fresh()->freeze_days, // сколько осталось
            ]
        ]);
    }
}
