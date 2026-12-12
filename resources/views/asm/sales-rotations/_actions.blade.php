{{--
    Aksi per baris sesuai status (dipakai tabel desktop & kartu mobile).
    Terjadwal: Ubah, Hapus. Berjalan: Ubah, Akhiri (Akhiri disembunyikan bila sudah diakhiri hari ini).
    Selesai: "-". Variabel dari induk: $r, $payload, $endedToday, $actionLink, $actionDanger.
--}}
@if ($r->isFinished())
    <span class="text-slate-400 dark:text-slate-500">-</span>
@else
    <div class="inline-flex items-center gap-4">
        <a href="{{ route('asm.sales-rotations.edit', $r) }}" class="{{ $actionLink }}"
           aria-label="Ubah rotasi {{ $r->sales?->name }} di {{ $r->area?->name }}">Ubah</a>
        @if ($r->isRunning() && $endedToday($r))
            {{-- Sudah diakhiri hari ini: tidak ada aksi kedua. --}}
        @elseif ($r->isRunning())
            <button type="button" class="{{ $actionDanger }}"
                    aria-label="Akhiri rotasi {{ $r->sales?->name }} di {{ $r->area?->name }}"
                    x-on:click="ask('end', {{ Js::from($payload($r)) }}, $el)">Akhiri</button>
        @else
            <button type="button" class="{{ $actionDanger }}"
                    aria-label="Hapus rotasi {{ $r->sales?->name }} di {{ $r->area?->name }}"
                    x-on:click="ask('delete', {{ Js::from($payload($r)) }}, $el)">Hapus</button>
        @endif
    </div>
@endif
