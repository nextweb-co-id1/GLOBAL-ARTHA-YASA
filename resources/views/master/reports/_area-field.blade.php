{{--
    Field Area bersama untuk form Export Laporan.
    Variabel: $prefix (id unik), $selected (?int), $areas, $allAreasText ("Semua area" / "Semua area saya").
--}}
<div class="min-w-0">
    <x-input-label for="{{ $prefix }}-area" value="Area" />
    <x-select-input id="{{ $prefix }}-area" name="area" class="mt-1.5 block h-11 w-full">
        <option value="">{{ $allAreasText }}</option>
        @foreach ($areas as $area)
            <option value="{{ $area->id }}" @selected($selected === $area->id)>{{ $area->name }}</option>
        @endforeach
    </x-select-input>
</div>
