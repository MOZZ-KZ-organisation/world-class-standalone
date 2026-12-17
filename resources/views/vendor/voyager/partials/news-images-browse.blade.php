@if($data->{$row->field} && $data->{$row->field}->count())
    @foreach($data->{$row->field} as $image)
        <img src="{{ Voyager::image($image->path) }}" style="width:50px">
    @endforeach
@else
    Нет изображений
@endif
