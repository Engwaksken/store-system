@props(['line', 'selected' => null])
{{-- Unit for one line-item row. Filled from the chosen item option's data-units by public/js/app.js (initUnits);
     stays hidden for items with no other units. Empty value = the item's base unit. --}}
<select name="lines[{{ $line }}][unit_id]" class="unit-select" data-unit-select data-selected="{{ $selected }}" aria-label="Unit" hidden></select>
