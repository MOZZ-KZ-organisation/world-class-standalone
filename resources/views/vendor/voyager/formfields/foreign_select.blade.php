@php
    $model  = $options->model;
    $key    = $options->key ?? 'id';
    $labels = array_map('trim', explode(',', $options->label ?? 'name'));
    $items  = $model::query()->orderBy($labels[0])->get();
    $current = old($row->field, $dataTypeContent->{$row->field} ?? request($row->field));
@endphp
<select class="form-control select2" name="{{ $row->field }}" @if($row->required) required @endif>
    @unless($row->required)<option value="">—</option>@endunless
    @foreach($items as $item)
        <option value="{{ $item->{$key} }}" @if((string) $current === (string) $item->{$key}) selected @endif>
            {{ collect($labels)->map(fn ($l) => $item->{$l})->filter()->implode(' · ') ?: ('#'.$item->{$key}) }}
        </option>
    @endforeach
</select>
