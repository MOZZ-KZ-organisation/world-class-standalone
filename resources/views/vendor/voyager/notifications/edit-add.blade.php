@php
    $edit = !is_null($dataTypeContent->getKey());
    $add  = !$edit;
    $audienceLabels = [
        'all'   => 'Всем пользователям',
        'club'  => 'Пользователям клуба',
        'users' => 'Выбранным пользователям',
    ];
    $audience = old('audience', $dataTypeContent->audience ?: 'all');
    $oldUsers = collect();
    if ($add && old('user_ids')) {
        $oldUsers = \App\Models\User::whereIn('id', (array) old('user_ids'))->get(['id', 'name', 'phone', 'email']);
    }
@endphp

@extends('voyager::master')

@section('page_title', __('voyager::generic.'.($edit ? 'edit' : 'add')).' '.$dataType->getTranslatedAttribute('display_name_singular'))

@section('page_header')
    <h1 class="page-title">
        <i class="{{ $dataType->icon }}"></i>
        {{ __('voyager::generic.'.($edit ? 'edit' : 'add')).' '.$dataType->getTranslatedAttribute('display_name_singular') }}
    </h1>
@stop

@section('content')
    <div class="page-content edit-add container-fluid">
        <div class="row">
            <div class="col-md-12">
                <div class="panel panel-bordered">
                    <form role="form" class="form-edit-add"
                          action="{{ $edit ? route('voyager.'.$dataType->slug.'.update', $dataTypeContent->getKey()) : route('voyager.'.$dataType->slug.'.store') }}"
                          method="POST">
                        @if($edit) {{ method_field('PUT') }} @endif
                        {{ csrf_field() }}

                        <div class="panel-body">
                            @if (count($errors) > 0)
                                <div class="alert alert-danger">
                                    <ul>
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="form-group">
                                <label class="control-label" for="title">Заголовок</label>
                                <input type="text" class="form-control" id="title" name="title" maxlength="255"
                                       required value="{{ old('title', $dataTypeContent->title) }}">
                            </div>

                            <div class="form-group">
                                <label class="control-label" for="body">Текст</label>
                                <textarea class="form-control" id="body" name="body" rows="4" maxlength="1000"
                                          required>{{ old('body', $dataTypeContent->body) }}</textarea>
                            </div>

                            @if ($add)
                                <div class="form-group">
                                    <label class="control-label">Кому отправить</label>
                                    @foreach ($audienceLabels as $value => $label)
                                        <div class="radio">
                                            <label>
                                                <input type="radio" name="audience" value="{{ $value }}"
                                                       {{ $audience === $value ? 'checked' : '' }}> {{ $label }}
                                            </label>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="form-group" id="club-box" style="display:none">
                                    <label class="control-label" for="club_id">Клуб</label>
                                    <select class="form-control" id="club_id" name="club_id">
                                        <option value="">— выберите клуб —</option>
                                        @foreach ($clubs as $club)
                                            <option value="{{ $club->id }}" {{ (string) old('club_id') === (string) $club->id ? 'selected' : '' }}>{{ $club->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group" id="users-box" style="display:none">
                                    <label class="control-label" for="user_ids">Пользователи</label>
                                    <select class="form-control" id="user_ids" name="user_ids[]" multiple="multiple" style="width:100%">
                                        @foreach ($oldUsers as $u)
                                            <option value="{{ $u->id }}" selected>{{ trim($u->name.' · '.($u->phone ?: $u->email)) }}</option>
                                        @endforeach
                                    </select>
                                    <p class="help-block">Начните вводить ФИО, номер телефона или email (от 2 символов). Максимум {{ \App\Http\Controllers\VoyagerNotificationController::MAX_SELECTED_USERS }}.</p>
                                </div>

                                <p class="help-block">Пуш уходит на устройства, где пользователь вошёл в приложение. Уведомление также появится в ленте приложения.</p>
                            @else
                                <div class="alert alert-info">
                                    <strong>{{ $audienceLabels[$dataTypeContent->audience] ?? $dataTypeContent->audience }}</strong>
                                    @if ($dataTypeContent->audience === 'club' && $dataTypeContent->club)
                                        — {{ $dataTypeContent->club->name }}
                                    @elseif ($dataTypeContent->audience === 'users')
                                        — {{ $dataTypeContent->recipients()->count() }} чел.
                                    @endif
                                    <br>Статус: {{ $dataTypeContent->status }}
                                    @if ($dataTypeContent->sent_at)
                                        ({{ $dataTypeContent->success_count }} из {{ $dataTypeContent->devices_count }} устройств, {{ $dataTypeContent->sent_at->format('d.m.Y H:i') }})
                                    @endif
                                    <br>Аудиторию изменить нельзя, пуш при сохранении повторно не отправляется.
                                </div>
                            @endif
                        </div>

                        <div class="panel-footer">
                            <button type="submit" class="btn btn-primary save">
                                {{ $edit ? __('voyager::generic.save') : 'Создать и отправить' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@stop

@section('javascript')
    @if ($add)
    <script>
        $(function () {
            function toggleBoxes() {
                var a = $('input[name=audience]:checked').val();
                $('#club-box').toggle(a === 'club');
                $('#users-box').toggle(a === 'users');
            }
            $('input[name=audience]').on('change', toggleBoxes);
            toggleBoxes();

            $('#user_ids').select2({
                placeholder: 'Поиск по ФИО, телефону или email',
                minimumInputLength: 2,
                closeOnSelect: false,
                language: {
                    inputTooShort: function () { return 'Введите минимум 2 символа'; },
                    noResults: function () { return 'Никого не найдено'; },
                    searching: function () { return 'Поиск…'; },
                    loadingMore: function () { return 'Загрузка…'; }
                },
                ajax: {
                    url: '{{ route('voyager.push-recipients.search') }}',
                    dataType: 'json',
                    delay: 300,
                    data: function (params) { return { q: params.term, page: params.page || 1 }; },
                    processResults: function (data) { return data; }
                }
            });
        });
    </script>
    @endif
@stop
