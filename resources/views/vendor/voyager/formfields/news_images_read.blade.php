@if($dataTypeContent->images && $dataTypeContent->images->count())
    @foreach($dataTypeContent->images as $image)
        <img src="{{ asset('storage/' . $image->path) }}" style="max-width:150px">
    @endforeach
@else
    Нет изображений
@endif
