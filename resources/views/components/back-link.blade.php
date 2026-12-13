@props(['href'])
{{-- Way back to the list, above the h1 of a detail page. Keep it outside the h1 and not a <p>: dialogs reuse both (loadPageIntoModal in app.js). --}}
<a class="back-link" href="{{ $href }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ $slot }}</a>
