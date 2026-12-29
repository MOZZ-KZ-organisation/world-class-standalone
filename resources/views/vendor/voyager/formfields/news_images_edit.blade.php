<div class="news-images-wrapper">
    <input type="file" name="new_images[]" multiple accept="image/*" class="">
    @if($edit && $images->count())
        <div class="existing-images" style="margin-top:10px; display:flex; gap:10px; flex-wrap:wrap;">
            @foreach($images as $img)
                <div style="position:relative; display:inline-block;">
                    <img src="{{ Voyager::image($img->path) }}" style="width:100px; height:auto; border:1px solid #ddd;">
                    <button type="button" class="btn btn-danger btn-sm remove-image"
                            data-id="{{ $img->id }}"
                            style="position:absolute; top:0; right:0;">
                        &times;
                    </button>
                </div>
            @endforeach
        </div>
    @elseif($edit)
        <p>Нет фотографий</p>
    @endif
</div>

@push('javascript')
<script>
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('remove-image')) {
        e.preventDefault();
        if (confirm('Удалить это фото?')) {
            fetch('/admin/news-images/' + e.target.dataset.id, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(resp => resp.json())
            .then(data => {
                if (data.status === 'ok') {
                    e.target.closest('div').remove();
                }
            });
        }
    }
});
</script>
@endpush
