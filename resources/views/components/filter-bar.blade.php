{{--
    Baris filter otomatis untuk halaman daftar master (GET / query string, bisa di-bookmark).

    - Select, input tanggal, checkbox & <x-searchable-select> di dalam slot: form langsung dikirim saat nilainya berubah.
    - Kolom cari: pakai <x-filter-search> (kirim otomatis 500 ms setelah berhenti mengetik / Enter).
    - Tanpa JavaScript: tombol submit sr-only membuat Enter tetap bekerja.
    - Parameter "page" tidak ikut dikirim, jadi paginasi kembali ke halaman 1.
    - Kolom kosong tidak dikirim supaya URL tetap bersih.
    - Di bawah filter (dipisah border): ringkasan "Menampilkan X dari Y ..." di kiri dan
      link "Hapus filter" di kanan (hanya jika ada filter aktif). Di mobile bertumpuk.

    Props (semua opsional):
    - action    : URL halaman daftar (juga URL "Hapus filter" bila clear-url kosong).
                  Default: url()->current().
    - clear-url : URL "Hapus filter" (opsional), mis. untuk tetap membawa tanggal terpilih.
    - label     : aria-label form, mis. "Filter outlet". Default "Filter".
    - id        : id <form> (opsional). Isi bila elemen di luar komponen perlu merujuk form
                  (mis. tombol dengan atribut form="..."). Default: "filter-form-<hash>", unik per halaman.
    - active    : bool, ada filter aktif?
    - summary   : teks ringkasan (opsional), mis. "Menampilkan 12 dari 40 outlet".
    - hidden    : [name => value] parameter yang ikut dibawa tanpa kontrol di baris filter
                  (mis. ['tanpa_lokasi' => '1'] dari link alert). Nilai kosong diabaikan.

    - grid      : kelas kolom grid (default "md:grid-cols-2 lg:grid-cols-6").
    - client    : bool. Untuk halaman yang memuat data lewat fetch (mis. peta): form TIDAK dikirim;
                  setiap perubahan memicu event 'filter-bar:change' (bubbles) dengan detail
                  { name: value, ... } dari semua kolom form. Halaman yang menyimpan nilai ke URL.
    - clear-label   : teks link pengosong filter (default "Hapus filter"), mis. "Atur ulang".
    - mobile-toggle : bool. Di bawah md kolom filter disembunyikan di balik tombol "Filter"
                      (dengan jumlah filter aktif dari active-count); md ke atas selalu tampil.
    - active-count  : jumlah filter aktif untuk tombol "Filter" (opsional).

    Slot: kolom filter. Form sudah berupa grid: 1 kolom (mobile), 2 kolom (md), 6 kolom (lg),
    gap 12px. Atur lebar kolom lewat class anak (mis. md:col-span-2 lg:col-span-2).

    Contoh:
        <x-filter-bar :action="route('master.outlets.index')" label="Filter outlet"
                      :active="$hasFilters" summary="Menampilkan 5 dari 9 outlet">
            <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" placeholder="..." />
            <div> <x-input-label .../> <x-select-input name="area">...</x-select-input> </div>
        </x-filter-bar>
--}}
@props([
    'action' => null,
    'label' => null,
    'id' => null,
    'active' => false,
    'summary' => null,
    'hidden' => [],
    'clearUrl' => null,
    'grid' => 'md:grid-cols-2 lg:grid-cols-6',
    'client' => false,
    'clearLabel' => 'Hapus filter',
    'mobileToggle' => false,
    'activeCount' => 0,
])

@php
    // Semua prop punya default aman: halaman boleh tidak mengirim action/label.
    $action = filled($action) ? (string) $action : url()->current();
    $label = filled($label) ? (string) $label : 'Filter';
    $hidden = is_array($hidden) ? $hidden : [];
    $activeCount = (int) $activeCount;

    // ID form: pakai prop id bila ada; jika tidak, hash action + label + nama route, ditambah
    // nomor urut per request supaya tetap unik bila ada lebih dari satu filter-bar di satu halaman.
    $filterBarSeq = (int) request()->attributes->get('filter-bar.seq', 0) + 1;
    request()->attributes->set('filter-bar.seq', $filterBarSeq);
    $formId = filled($id)
        ? (string) $id
        : 'filter-form-'.substr(md5($action.'|'.$label.'|'.(request()->route()?->getName() ?? '')), 0, 8)
            .($filterBarSeq > 1 ? '-'.$filterBarSeq : '');
@endphp

<div {{ $attributes }} @if ($mobileToggle) x-data="{ filtersOpen: false }" @endif>
    @if ($mobileToggle)
        <button type="button" x-on:click="filtersOpen = ! filtersOpen"
                aria-controls="{{ $formId }}" x-bind:aria-expanded="filtersOpen.toString()" aria-expanded="false"
                x-bind:class="filtersOpen ? 'mb-3 border-blue-700 bg-blue-50 text-blue-900 dark:border-blue-500 dark:bg-blue-500/10 dark:text-blue-200' : 'border-slate-300 bg-white text-slate-900 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800'"
                class="inline-flex h-11 items-center gap-2 rounded-lg border px-4 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 md:hidden dark:focus-visible:ring-blue-500">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
            </svg>
            <span>Filter</span>
            @if ($activeCount > 0)
                <span class="tabular-nums text-slate-500 dark:text-slate-400">({{ $activeCount }})</span>
            @endif
        </button>
    @endif
    <form method="GET" action="{{ $action }}" role="search" aria-label="{{ $label }}" id="{{ $formId }}"
          @if ($client) data-filter-client @endif
          {{-- mobile-toggle: tertutup sejak awal (tanpa kedip sebelum Alpine jalan); dibuka = !grid. --}}
          @if ($mobileToggle) x-bind:class="filtersOpen ? '!grid' : ''" @endif
          x-data="{
              submitting: false,
              submit() {
                  {{-- $el, bukan $root: bila dipanggil dari komponen anak (x-filter-search),
                       $root menunjuk ke komponen anak itu, bukan ke <form>. --}}
                  const form = this.$el.closest('form');
                  if (! form) return;
                  @if ($client)
                      form.dispatchEvent(new CustomEvent('filter-bar:change', {
                          bubbles: true,
                          detail: Object.fromEntries(new FormData(form)),
                      }));
                      return;
                  @endif
                  if (this.submitting) return;
                  this.submitting = true;
                  form.requestSubmit();
              },
          }"
          {{-- [data-searchable-select]: input hidden <x-searchable-select>, yang mengirim 'change'
               setelah nilainya diperbarui. --}}
          x-on:change="if ($event.target.matches('select, input[type=date], input[type=checkbox], input[data-searchable-select]')) submit()"
          @if ($client)
          x-on:submit.prevent="submit()"
          @else
          x-on:submit="
              submitting = true;
              {{-- Kolom kosong tidak dikirim (URL bersih); diaktifkan lagi saat kembali lewat tombol Back. --}}
              $root.querySelectorAll('input[name], select[name]').forEach(el => { if (el.value === '') el.disabled = true; });
          "
          x-on:pageshow.window="submitting = false; $root.querySelectorAll('[name]').forEach(el => el.disabled = false)"
          @endif
          class="{{ $mobileToggle ? 'hidden md:grid' : 'grid' }} grid-cols-1 items-start gap-3 {{ $grid }}">
        @foreach ($hidden as $name => $value)
            @if (filled($value))
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach

        {{ $slot }}

        {{-- Enter tetap bekerja tanpa JavaScript. --}}
        <button type="submit" class="sr-only">Terapkan filter</button>
    </form>

    @if (filled($summary) || $active)
        <div class="-mx-4 mt-4 flex flex-col gap-1 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6 dark:border-slate-800">
            <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">{{ $summary }}</p>
            @if ($active)
                <a href="{{ $clearUrl ?? $action }}"
                   class="inline-flex min-h-[44px] items-center self-start rounded text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 sm:self-auto dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">{{ $clearLabel }}</a>
            @endif
        </div>
    @endif
</div>
