{{--
    Baris filter otomatis untuk halaman daftar master (GET / query string, bisa di-bookmark).

    - Select, input tanggal & <x-searchable-select> di dalam slot: form langsung dikirim saat nilainya berubah.
    - Kolom cari: pakai <x-filter-search> (kirim otomatis 500 ms setelah berhenti mengetik / Enter).
    - Tanpa JavaScript: tombol submit sr-only membuat Enter tetap bekerja.
    - Parameter "page" tidak ikut dikirim, jadi paginasi kembali ke halaman 1.
    - Kolom kosong tidak dikirim supaya URL tetap bersih.
    - Di bawah filter (dipisah border): ringkasan "Menampilkan X dari Y ..." di kiri dan
      link "Hapus filter" di kanan (hanya jika ada filter aktif). Di mobile bertumpuk.

    Props:
    - action    : URL halaman daftar (juga URL "Hapus filter" bila clear-url kosong).
    - clear-url : URL "Hapus filter" (opsional), mis. untuk tetap membawa tanggal terpilih.
    - label     : aria-label form, mis. "Filter outlet".
    - active    : bool, ada filter aktif?
    - summary   : teks ringkasan (opsional), mis. "Menampilkan 12 dari 40 outlet".
    - hidden    : [name => value] parameter yang ikut dibawa tanpa kontrol di baris filter
                  (mis. ['tanpa_lokasi' => '1'] dari link alert). Nilai kosong diabaikan.

    - grid      : kelas kolom grid (default "md:grid-cols-2 lg:grid-cols-6").
    - client    : bool. Untuk halaman yang memuat data lewat fetch (mis. peta): form TIDAK dikirim;
                  setiap perubahan memicu event 'filter-bar:change' (bubbles) dengan detail
                  { name: value, ... } dari semua kolom form. Halaman yang menyimpan nilai ke URL.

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
    'action',
    'label' => 'Filter',
    'active' => false,
    'summary' => null,
    'hidden' => [],
    'clearUrl' => null,
    'grid' => 'md:grid-cols-2 lg:grid-cols-6',
    'client' => false,
])

<div {{ $attributes }}>
    <form method="GET" action="{{ $action }}" role="search" aria-label="{{ $label }}"
          @if ($client) data-filter-client @endif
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
          x-on:change="if ($event.target.matches('select, input[type=date], input[data-searchable-select]')) submit()"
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
          class="grid grid-cols-1 items-start gap-3 {{ $grid }}">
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
                   class="inline-flex min-h-[44px] items-center self-start rounded text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 sm:self-auto dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">Hapus filter</a>
            @endif
        </div>
    @endif
</div>
