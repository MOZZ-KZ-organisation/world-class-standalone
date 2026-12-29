{{-- Колонка «Доставлено». Ожидает $notification. --}}
@if ($notification->status === 'pending')
    <span class="label label-default">В очереди</span>
@elseif ($notification->status === 'sending')
    <span class="label label-info">Отправляется…</span>
@elseif ($notification->status === 'failed')
    <span class="label label-danger">Ошибка</span>
    @if ($notification->devices_count)
        <small class="text-muted">{{ $notification->success_count }} из {{ $notification->devices_count }}</small>
    @endif
@elseif (! $notification->sent_at)
    {{-- Создано до появления рассылки: пуш не отправлялся. --}}
    —
@elseif ($notification->devices_count === 0)
    <span class="label label-default">Нет устройств</span>
@else
    <span class="label label-{{ $notification->success_count >= $notification->devices_count ? 'success' : 'warning' }}">{{ $notification->success_count }} из {{ $notification->devices_count }}</span>
    <br><small class="text-muted">{{ $notification->sent_at->format('d.m.Y H:i') }}</small>
@endif
