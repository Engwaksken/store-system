{{-- Photo proof picker for a new receipt / issue. $label, $required (bool), $hint. On phones "capture" opens the camera. --}}
<div class="field photo-input">
    <label for="photos-input">{{ $label }} @unless($required)<span class="muted">(optional)</span>@endunless</label>
    <input id="photos-input" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple @if($required) required @endif>
    <span class="hint">{{ $hint ?? 'Up to 6 photos or scans, 8 MB each.' }}</span>
    @error('photos')<span class="error">{{ $message }}</span>@enderror
    @error('photos.*')<span class="error">{{ $message }}</span>@enderror
</div>
