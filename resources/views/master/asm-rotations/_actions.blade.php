{{--
    Aksi per baris (dipakai tabel desktop & kartu mobile). Semua status: Ubah & Hapus
    (soft delete, dengan dialog konfirmasi sesuai status). Berjalan: juga Akhiri.
    Variabel dari induk: $r, $payload, $actionLink, $actionDanger.
--}}
<div class="inline-flex flex-wrap items-center justify-end gap-x-4">
    <a href="{{ route('master.asm-rotations.edit', $r) }}" class="{{ $actionLink }}"
       aria-label="Ubah rotasi {{ $r->asm?->name }} di {{ $r->area?->name }}">Ubah</a>
    @if ($r->isRunning())
        <button type="button" class="{{ $actionDanger }}"
                aria-label="Akhiri rotasi {{ $r->asm?->name }} di {{ $r->area?->name }}"
                x-on:click="ask('end', {{ Js::from($payload($r)) }}, $el)">Akhiri</button>
    @endif
    <button type="button" class="{{ $actionDanger }}"
            aria-label="Hapus rotasi {{ $r->asm?->name }} di {{ $r->area?->name }}"
            x-on:click="ask('delete', {{ Js::from($payload($r)) }}, $el)">Hapus</button>
</div>
