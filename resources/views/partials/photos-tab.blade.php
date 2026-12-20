{{-- Photo proof gallery + add form. $doc (StockReceipt|MaterialIssue), $action (upload URL). --}}
@php($photos = $doc->photos)
@php($canAttach = app(\App\Services\PhotoProof::class)->canAttach(auth()->user(), $doc))
<x-tab title="Photos" icon="fa-camera" :count="$photos->count()" name="photos">
    @if($photos->isEmpty())
        <p class="empty">No photos yet.@if($doc instanceof \App\Models\StockReceipt && $doc->type === 'purchase') A photo of the signed delivery note proves what arrived.@endif</p>
    @else
        <div class="photo-grid">
            @foreach($photos as $p)
                <figure class="photo-card">
                    <a href="{{ route('photos.show', $p) }}" target="_blank" rel="noopener">
                        @if($p->isImage())<img src="{{ route('photos.show', $p) }}" alt="{{ $p->kindLabel() }}{{ $p->caption ? ': '.$p->caption : '' }}" loading="lazy">
                        @else<span class="photo-file"><i class="fas fa-file-pdf"></i> {{ $p->original_name ?: 'PDF' }}</span>@endif
                    </a>
                    <figcaption><strong>{{ $p->kindLabel() }}</strong>@if($p->caption) · {{ $p->caption }}@endif<br><span class="muted">{{ $p->uploader->name }} · {{ $p->created_at->format('d M Y H:i') }}</span></figcaption>
                </figure>
            @endforeach
        </div>
    @endif
    @if($canAttach)
        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="form-grid no-print" style="margin-top:1rem;align-items:end">
            @csrf
            <div class="field"><label for="photo_kind">What it shows</label><select id="photo_kind" name="kind">@foreach(\App\Models\DocumentPhoto::KINDS_FOR[$doc::class] as $k)<option value="{{ $k }}">{{ \App\Models\DocumentPhoto::KINDS[$k] }}</option>@endforeach</select></div>
            <div class="field"><label for="photo_files">Photos</label><input id="photo_files" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple required></div>
            <div class="field"><label for="photo_caption">Caption <span class="muted">(optional)</span></label><input id="photo_caption" type="text" name="caption" maxlength="255"></div>
            <div class="field"><button class="btn secondary"><i class="fas fa-upload"></i> Add photo</button></div>
        </form>
        @error('photos')<p class="error">{{ $message }}</p>@enderror @error('photos.*')<p class="error">{{ $message }}</p>@enderror
    @endif
</x-tab>
