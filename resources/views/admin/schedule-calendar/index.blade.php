@extends('voyager::master')

@section('page_title', 'Расписание')

@section('page_header')
    <h1 class="page-title">
        <i class="voyager-calendar"></i> Управление расписаниями
    </h1>
@stop

@section('css')
    <style>
        .sc-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 15px; }
        .sc-toolbar .form-group { margin: 0; min-width: 220px; }
        .sc-tabs { margin-left: auto; }
        .sc-tabs .btn.active { background: #22A7F0; color: #fff; }
        .sc-nav { display: flex; align-items: center; gap: 8px; }
        .sc-nav h4 { margin: 0; min-width: 260px; text-align: center; }

        .sc-grid-wrap { overflow-x: auto; border: 1px solid #e5e5e5; background: #fff; }
        .sc-grid {
            display: grid;
            min-width: 900px;
        }
        .sc-grid-header, .sc-grid-body {
            display: grid;
            grid-template-columns: 70px repeat(var(--cols), 1fr);
        }
        .sc-grid-header > div {
            padding: 8px 6px;
            font-weight: 600;
            text-align: center;
            border-bottom: 2px solid #e5e5e5;
            border-left: 1px solid #f0f0f0;
            background: #fafafa;
            position: sticky;
            top: 0;
        }
        .sc-time-col { border-left: none !important; }
        .sc-grid-body { position: relative; }
        .sc-time-labels { position: relative; border-right: 1px solid #f0f0f0; }
        .sc-time-labels span {
            position: absolute; right: 6px; transform: translateY(-50%);
            font-size: 11px; color: #999;
        }
        .sc-day-col {
            position: relative;
            border-left: 1px solid #f0f0f0;
            background-image: repeating-linear-gradient(to bottom, #f5f5f5 0, #f5f5f5 1px, transparent 1px, transparent 60px);
        }
        .sc-event {
            position: absolute;
            left: 3px; right: 3px;
            background: #22A7F0;
            color: #fff;
            border-radius: 4px;
            padding: 4px 6px;
            font-size: 11px;
            line-height: 1.3;
            overflow: hidden;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(0,0,0,.2);
        }
        .sc-event small { display: block; opacity: .85; }
        .sc-event.full { background: #E74C3C; }
        .sc-add-slot { position: absolute; left: 3px; right: 3px; height: 60px; cursor: pointer; }
        .sc-add-slot:hover { background: rgba(34,167,240,.08); }
    </style>
@stop

@section('content')
    <div class="page-content container-fluid">

        <div class="sc-toolbar">
            <div class="form-group">
                <label>Клуб</label>
                <select id="sc-club" class="form-control">
                    <option value="">Все клубы</option>
                    @foreach($clubs as $club)
                        <option value="{{ $club->id }}">{{ $club->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group" id="sc-hall-filter-wrap" style="display:none;">
                <label>Зал</label>
                <select id="sc-hall-filter" class="form-control">
                    <option value="">Все залы</option>
                </select>
            </div>

            <div class="sc-nav">
                <button class="btn btn-default" id="sc-prev"><i class="voyager-angle-left"></i></button>
                <h4 id="sc-range-label"></h4>
                <button class="btn btn-default" id="sc-next"><i class="voyager-angle-right"></i></button>
            </div>

            <button class="btn btn-success" id="sc-add-btn"><i class="voyager-plus"></i> Добавить занятие</button>

            <div class="btn-group sc-tabs">
                <button class="btn btn-default active" data-mode="week">По неделям</button>
                <button class="btn btn-default" data-mode="day">По дням</button>
            </div>
        </div>

        <div class="sc-grid-wrap">
            <div class="sc-grid" id="sc-grid">
                <div class="sc-grid-header" id="sc-grid-header"></div>
                <div class="sc-grid-body" id="sc-grid-body"></div>
            </div>
        </div>

    </div>

    {{-- Модальное окно добавления / редактирования занятия --}}
    <div class="modal fade" id="sc-modal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="sc-form">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                        <h4 class="modal-title" id="sc-modal-title">Занятие</h4>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="sc-id" name="id">

                        <div class="form-group">
                            <label>Клуб</label>
                            <select class="form-control" id="sc-f-club" name="club_id">
                                <option value="">—</option>
                                @foreach($clubs as $club)
                                    <option value="{{ $club->id }}">{{ $club->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Шаблон занятия</label>
                            <select class="form-control" id="sc-f-template">
                                <option value="">— выбрать из сохранённых —</option>
                                @foreach($templates as $template)
                                    <option
                                        value="{{ $template->id }}"
                                        data-title="{{ $template->title }}"
                                        data-description="{{ $template->description }}"
                                        data-duration="{{ $template->duration }}"
                                    >{{ $template->title }}</option>
                                @endforeach
                            </select>
                            <span class="help-block" style="font-size:11px;color:#999;">Заполнит название/описание/длительность ниже — можно поправить перед сохранением.</span>
                        </div>

                        <div class="form-group">
                            <label>Заголовок</label>
                            <input type="text" class="form-control" id="sc-f-title" name="title" required>
                        </div>

                        <div class="form-group">
                            <label>Описание</label>
                            <textarea class="form-control" id="sc-f-description" name="description" rows="3"></textarea>
                        </div>

                        <div class="form-group">
                            <label>Тренер</label>
                            <select class="form-control" id="sc-f-instructor" name="instructor_id" required>
                                <option value="">—</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Зал</label>
                            <select class="form-control" id="sc-f-hall" name="hall_id" required>
                                <option value="">—</option>
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-sm-6 form-group">
                                <label>Дата</label>
                                <input type="date" class="form-control" id="sc-f-date" name="date" required>
                            </div>
                            <div class="col-sm-6 form-group">
                                <label>Время начала</label>
                                <input type="time" class="form-control" id="sc-f-start" name="start_time" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-4 form-group">
                                <label>Длительность (мин)</label>
                                <input type="number" min="1" class="form-control" id="sc-f-duration" name="duration" required>
                            </div>
                            <div class="col-sm-4 form-group">
                                <label>Кол-во мест</label>
                                <input type="number" min="0" class="form-control" id="sc-f-capacity" name="capacity" required>
                            </div>
                            <div class="col-sm-4 form-group">
                                <label>Забронировано</label>
                                <input type="number" min="0" class="form-control" id="sc-f-booked" name="booked_count" value="0">
                            </div>
                        </div>

                        <div class="alert alert-danger" id="sc-form-error" style="display:none;"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-danger pull-left" id="sc-delete-btn" style="display:none;">Удалить</button>
                        <button type="button" class="btn btn-default" data-dismiss="modal">Отмена</button>
                        <button type="submit" class="btn btn-primary">Сохранить</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@stop

@section('javascript')
    <script>
    (function () {
        var csrf = document.querySelector('meta[name="csrf-token"]').content;
        var baseUrl = '{{ url('admin/schedule-calendar') }}';

        var state = {
            mode: 'week',
            clubId: '',
            hallId: '',
            anchor: new Date(), // any date inside the current week / the current day
            halls: [],
            instructors: [],
            events: [],
        };

        var DAY_START_HOUR = 6;
        var DAY_END_HOUR = 23;
        var PX_PER_HOUR = 60;
        var RU_DAYS = ['Вс', 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб'];
        var RU_DAYS_FULL = ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'];
        var RU_MONTHS = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];

        function pad(n) { return n < 10 ? '0' + n : '' + n; }
        function toISODate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
        function startOfWeek(d) {
            var day = d.getDay() === 0 ? 7 : d.getDay(); // Monday = 1 ... Sunday = 7
            var res = new Date(d);
            res.setDate(d.getDate() - (day - 1));
            res.setHours(0, 0, 0, 0);
            return res;
        }
        function addDays(d, n) { var r = new Date(d); r.setDate(r.getDate() + n); return r; }

        function rangeForCurrentView() {
            if (state.mode === 'week') {
                var start = startOfWeek(state.anchor);
                var end = addDays(start, 6);
                return { start: start, end: end };
            }
            return { start: state.anchor, end: state.anchor };
        }

        function renderRangeLabel() {
            var r = rangeForCurrentView();
            var label;
            if (state.mode === 'week') {
                label = 'Неделя ' + r.start.getDate() + ' ' + RU_MONTHS[r.start.getMonth()] +
                    ' — ' + r.end.getDate() + ' ' + RU_MONTHS[r.end.getMonth()];
            } else {
                label = RU_DAYS_FULL[r.start.getDay()] + ', ' + r.start.getDate() + ' ' + RU_MONTHS[r.start.getMonth()];
            }
            document.getElementById('sc-range-label').textContent = label;
        }

        function fetchMeta() {
            return fetch(baseUrl + '/meta?club_id=' + encodeURIComponent(state.clubId))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    state.halls = data.halls;
                    state.instructors = data.instructors;
                    fillHallFilter();
                    fillModalSelects();
                });
        }

        function fillHallFilter() {
            var sel = document.getElementById('sc-hall-filter');
            sel.innerHTML = '<option value="">Все залы</option>';
            state.halls.forEach(function (h) {
                var opt = document.createElement('option');
                opt.value = h.id; opt.textContent = h.name;
                sel.appendChild(opt);
            });
            document.getElementById('sc-hall-filter-wrap').style.display = state.mode === 'day' ? '' : 'none';
        }

        function fillModalSelects() {
            var hallSel = document.getElementById('sc-f-hall');
            hallSel.innerHTML = '<option value="">—</option>';
            state.halls.forEach(function (h) {
                var opt = document.createElement('option');
                opt.value = h.id; opt.textContent = h.name;
                hallSel.appendChild(opt);
            });

            var instrSel = document.getElementById('sc-f-instructor');
            instrSel.innerHTML = '<option value="">—</option>';
            state.instructors.forEach(function (i) {
                var opt = document.createElement('option');
                opt.value = i.id; opt.textContent = i.name;
                instrSel.appendChild(opt);
            });
        }

        function fetchEvents() {
            var r = rangeForCurrentView();
            var url = baseUrl + '/events?start_date=' + toISODate(r.start) + '&end_date=' + toISODate(r.end);
            if (state.clubId) url += '&club_id=' + encodeURIComponent(state.clubId);
            return fetch(url).then(function (res) { return res.json(); }).then(function (data) {
                state.events = data.data;
            });
        }

        function timeToMinutes(t) {
            var parts = t.split(':');
            return parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
        }

        function buildGrid() {
            var header = document.getElementById('sc-grid-header');
            var body = document.getElementById('sc-grid-body');
            header.innerHTML = '';
            body.innerHTML = '';

            var columns; // [{key, label, date, hallId}]
            var r = rangeForCurrentView();

            if (state.mode === 'week') {
                columns = [];
                for (var i = 0; i < 7; i++) {
                    var d = addDays(r.start, i);
                    columns.push({ date: d, label: RU_DAYS[d.getDay()] + ' ' + d.getDate() + '.' + pad(d.getMonth() + 1) });
                }
            } else {
                var halls = state.hallId
                    ? state.halls.filter(function (h) { return String(h.id) === String(state.hallId); })
                    : state.halls;
                if (!halls.length) halls = [{ id: '', name: 'Зал не указан' }];
                columns = halls.map(function (h) { return { date: r.start, hallId: h.id, label: h.name }; });
            }

            document.getElementById('sc-grid').style.setProperty('--cols', columns.length);

            var timeCorner = document.createElement('div');
            timeCorner.className = 'sc-time-col';
            header.appendChild(timeCorner);
            columns.forEach(function (c) {
                var el = document.createElement('div');
                el.textContent = c.label;
                header.appendChild(el);
            });

            var totalHours = DAY_END_HOUR - DAY_START_HOUR;
            var gridHeight = totalHours * PX_PER_HOUR;

            var timeLabels = document.createElement('div');
            timeLabels.className = 'sc-time-labels';
            timeLabels.style.height = gridHeight + 'px';
            for (var h = DAY_START_HOUR; h <= DAY_END_HOUR; h++) {
                var span = document.createElement('span');
                span.style.top = ((h - DAY_START_HOUR) * PX_PER_HOUR) + 'px';
                span.textContent = pad(h) + ':00';
                timeLabels.appendChild(span);
            }
            body.appendChild(timeLabels);

            columns.forEach(function (col) {
                var colEl = document.createElement('div');
                colEl.className = 'sc-day-col';
                colEl.style.height = gridHeight + 'px';

                // click on empty area -> add
                colEl.addEventListener('click', function (e) {
                    if (e.target !== colEl) return;
                    var rect = colEl.getBoundingClientRect();
                    var offsetY = e.clientY - rect.top;
                    var minutesFromStart = Math.round((offsetY / PX_PER_HOUR) * 60 / 15) * 15;
                    var startMinutes = DAY_START_HOUR * 60 + Math.max(0, minutesFromStart);
                    openModal({
                        date: toISODate(col.date),
                        hall_id: col.hallId || '',
                        start_time: pad(Math.floor(startMinutes / 60)) + ':' + pad(startMinutes % 60),
                    });
                });

                var dateKey = toISODate(col.date);
                var dayEvents = state.events.filter(function (ev) {
                    if (ev.date !== dateKey) return false;
                    if (state.mode === 'day' && col.hallId) return String(ev.hall_id) === String(col.hallId);
                    return true;
                });

                dayEvents.forEach(function (ev) {
                    var startMin = timeToMinutes(ev.start_time) - DAY_START_HOUR * 60;
                    var top = (startMin / 60) * PX_PER_HOUR;
                    var height = Math.max(24, (ev.duration / 60) * PX_PER_HOUR - 2);

                    var block = document.createElement('div');
                    block.className = 'sc-event' + (ev.booked_count >= ev.capacity && ev.capacity > 0 ? ' full' : '');
                    block.style.top = top + 'px';
                    block.style.height = height + 'px';
                    block.innerHTML = '<strong>' + ev.start_time + ' ' + escapeHtml(ev.title) + '</strong>' +
                        '<small>' + escapeHtml(ev.hall || '') + (ev.instructor ? ' · ' + escapeHtml(ev.instructor) : '') + '</small>';
                    block.addEventListener('click', function (e) {
                        e.stopPropagation();
                        openModal(ev, true);
                    });
                    colEl.appendChild(block);
                });

                body.appendChild(colEl);
            });
        }

        function escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function openModal(data, isEdit) {
            document.getElementById('sc-form-error').style.display = 'none';
            document.getElementById('sc-modal-title').textContent = isEdit ? 'Редактировать занятие' : 'Новое занятие';
            document.getElementById('sc-delete-btn').style.display = isEdit ? '' : 'none';

            document.getElementById('sc-f-template').value = '';
            document.getElementById('sc-id').value = data.id || '';
            document.getElementById('sc-f-club').value = data.club_id || state.clubId || '';
            document.getElementById('sc-f-title').value = data.title || '';
            document.getElementById('sc-f-description').value = data.description || '';
            document.getElementById('sc-f-instructor').value = data.instructor_id || '';
            document.getElementById('sc-f-hall').value = data.hall_id || '';
            document.getElementById('sc-f-date').value = data.date || '';
            document.getElementById('sc-f-start').value = data.start_time || '';
            document.getElementById('sc-f-duration').value = data.duration || 45;
            document.getElementById('sc-f-capacity').value = data.capacity != null ? data.capacity : 20;
            document.getElementById('sc-f-booked').value = data.booked_count || 0;

            $('#sc-modal').modal('show');
        }

        $('#sc-f-template').on('change', function () {
            var opt = $(this).find(':selected');
            if (!opt.val()) return;
            document.getElementById('sc-f-title').value = opt.data('title') || '';
            document.getElementById('sc-f-description').value = opt.data('description') || '';
            if (opt.data('duration')) {
                document.getElementById('sc-f-duration').value = opt.data('duration');
            }
        });

        function submitForm(e) {
            e.preventDefault();
            var id = document.getElementById('sc-id').value;
            var payload = {
                club_id: document.getElementById('sc-f-club').value || null,
                title: document.getElementById('sc-f-title').value,
                description: document.getElementById('sc-f-description').value,
                instructor_id: document.getElementById('sc-f-instructor').value,
                hall_id: document.getElementById('sc-f-hall').value,
                date: document.getElementById('sc-f-date').value,
                start_time: document.getElementById('sc-f-start').value,
                duration: document.getElementById('sc-f-duration').value,
                capacity: document.getElementById('sc-f-capacity').value,
                booked_count: document.getElementById('sc-f-booked').value,
            };

            var url = baseUrl + (id ? '/' + id : '');
            var method = id ? 'PUT' : 'POST';

            fetch(url, {
                method: method,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: JSON.stringify(payload),
            }).then(function (res) {
                if (!res.ok) return res.json().then(function (b) { throw b; });
                return res.json();
            }).then(function () {
                $('#sc-modal').modal('hide');
                reload();
            }).catch(function (err) {
                var msg = err && err.message ? err.message : 'Проверьте заполненные поля';
                if (err && err.errors) {
                    msg = Object.values(err.errors).map(function (a) { return a.join(', '); }).join(' ');
                }
                var box = document.getElementById('sc-form-error');
                box.textContent = msg;
                box.style.display = '';
            });
        }

        function deleteEvent() {
            var id = document.getElementById('sc-id').value;
            if (!id) return;
            if (!confirm('Удалить занятие? (только эта неделя — остальные недели останутся)')) return;
            fetch(baseUrl + '/' + id, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            }).then(function () {
                $('#sc-modal').modal('hide');
                reload();
            });
        }

        function reload() {
            renderRangeLabel();
            fetchEvents().then(buildGrid);
        }

        document.querySelectorAll('.sc-tabs button').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.sc-tabs button').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                state.mode = btn.getAttribute('data-mode');
                fillHallFilter();
                reload();
            });
        });

        document.getElementById('sc-club').addEventListener('change', function () {
            state.clubId = this.value;
            fetchMeta().then(reload);
        });

        document.getElementById('sc-hall-filter').addEventListener('change', function () {
            state.hallId = this.value;
            buildGrid();
        });

        document.getElementById('sc-prev').addEventListener('click', function () {
            state.anchor = addDays(state.anchor, state.mode === 'week' ? -7 : -1);
            reload();
        });
        document.getElementById('sc-next').addEventListener('click', function () {
            state.anchor = addDays(state.anchor, state.mode === 'week' ? 7 : 1);
            reload();
        });

        document.getElementById('sc-add-btn').addEventListener('click', function () {
            openModal({ date: toISODate(state.mode === 'day' ? state.anchor : new Date()) }, false);
        });

        document.getElementById('sc-form').addEventListener('submit', submitForm);
        document.getElementById('sc-delete-btn').addEventListener('click', deleteEvent);

        fetchMeta().then(reload);
    })();
    </script>
@stop