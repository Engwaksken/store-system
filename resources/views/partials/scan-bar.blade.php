{{-- Scan box. USB / Bluetooth scanners type the code and press Enter; "Camera" uses the phone camera where the browser
     can read barcodes. mode: lines (fill the next row of $target), count (jump to the counted box of that item), open (go to the item). --}}
@php($mode = $mode ?? 'lines')
<div class="scan-bar no-print" data-scan="{{ $mode }}" @isset($target) data-scan-target="{{ $target }}" @endisset data-lookup="{{ route('items.lookup') }}" data-open="{{ route('scan.open') }}">
    <label class="sr-only" for="scan-{{ $mode }}">Scan a barcode</label>
    <input id="scan-{{ $mode }}" type="text" data-scan-input autocomplete="off" placeholder="{{ $placeholder ?? 'Scan or type a barcode / SKU, then Enter' }}" maxlength="64">
    <button type="button" class="btn secondary small" data-scan-camera hidden><i class="fas fa-camera"></i> Camera</button>
    @if($mode === 'count')<label class="check"><input type="checkbox" data-scan-add-one> Add 1 per scan</label>@endif
    <span class="scan-msg muted" role="status" aria-live="polite" data-scan-msg></span>
    <div data-scan-video-box hidden style="flex-basis:100%"><video class="scan-video" data-scan-video playsinline muted></video><br><button type="button" class="btn secondary small" data-scan-stop>Stop camera</button></div>
</div>
