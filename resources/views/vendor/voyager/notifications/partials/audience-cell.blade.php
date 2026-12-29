{{-- Колонка «Кому». Ожидает $notification и (необязательно) $recipientCounts [id => кол-во]. --}}
@php
    $audience = $notification->audience ?: ($notification->club_id ? 'club' : 'all');
@endphp
@if ($audience === 'club')
    Клуб: {{ optional($notification->club)->name ?? '—' }}
@elseif ($audience === 'users')
    Выбранные: {{ ($recipientCounts ?? collect())[$notification->id] ?? 0 }} чел.
@else
    Все
@endif
