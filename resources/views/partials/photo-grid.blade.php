{{-- Photo gallery of $photos (DocumentPhoto). A picture opens in the full-screen viewer (app.js initPhotos), or in a new
     tab without JavaScript; a PDF always opens in a new tab. --}}
<div class="photo-grid">
    @foreach($photos as $p)
        <figure class="photo-card">
            <a href="{{ route('photos.show', $p) }}" target="_blank" rel="noopener" @if($p->isImage()) data-lightbox @endif>
                @if($p->isImage())<img src="{{ route('photos.show', $p) }}" alt="{{ $p->kindLabel() }}{{ $p->caption ? ': '.$p->caption : '' }}" loading="lazy" decoding="async">
                @else<span class="photo-file"><i class="fas fa-file-pdf" aria-hidden="true"></i> {{ $p->original_name ?: 'PDF' }}</span>@endif
            </a>
            <figcaption><strong>{{ $p->kindLabel() }}</strong>@if($p->caption) · {{ $p->caption }}@endif<br><span class="muted">{{ $p->uploader->name }} · {{ local_time($p->created_at) }}</span></figcaption>
        </figure>
    @endforeach
</div>
