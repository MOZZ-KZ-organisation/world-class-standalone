{{-- Фильтр по клубу. Обычная GET-форма, без JS с URLSearchParams —
     максимально надёжный способ перезагрузить страницу с параметром
     admin_club=ID. Дальше он читается во вьюхе browse.blade.php и
     фильтрует уже полученную коллекцию $dataTypeContent. --}}
<form method="GET" action="{{ url()->current() }}" class="form-inline" style="margin-bottom:15px;">
    <div class="form-group">
        <label style="margin-right:8px;">Клуб</label>
        <select name="admin_club" class="form-control" onchange="this.form.submit()">
            <option value="">Все клубы</option>
            @foreach(\App\Models\Club::orderBy('name')->get() as $filterClub)
                <option value="{{ $filterClub->id }}" @if((string) request('admin_club') === (string) $filterClub->id) selected @endif>
                    {{ $filterClub->name }}
                </option>
            @endforeach
        </select>
    </div>
</form>