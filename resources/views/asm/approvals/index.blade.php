{{--
    Approval ASM: kotak masuk semua dokumen yang menunggu persetujuan ASM.
    Proses setuju/tolak TIDAK di halaman ini; tiap baris "Periksa" membuka halaman
    detail masing-masing (Rekap Order, Report Konsinyasi, Validasi Konsinyasi Sales,
    Cuti Sales, Detail Absensi), aksi tetap di sana.

    Variabel:
      $filters      : array{type, sales, dari, sampai, q, page}
      $counts       : array<string, int> per jenis (order, lapor, titip, retur, bayar, cuti, absen)
      $items        : LengthAwarePaginator<array<string, mixed>>
      $salesOptions : Collection<User>
      $hasAreas     : bool
      $typeLabels   : array<string, string>
--}}
@php
    use App\Services\AsmApprovalInboxService;
    use Carbon\CarbonImmutable;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';

    $tz = 'Asia/Jakarta';
    $now = CarbonImmutable::now($tz);
    $local = fn ($dt) => $dt instanceof \DateTimeInterface
        ? CarbonImmutable::instance($dt)->setTimezone($tz)->locale('id')
        : ($dt instanceof \Carbon\CarbonInterface ? $dt->copy()->setTimezone($tz)->locale('id') : null);

    $dateLabel = fn ($dt) => $local($dt)?->isoFormat('D MMM') ?? '-';
    $agoLabel  = fn ($dt) => $local($dt)?->diffForHumans($now) ?? '';

    // Baris lebih dari 1 hari menunggu → tanggal merah
    $isLate = fn (array $item) => $now->diffInHours($item['submitted_at'], false) <= -24;

    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $rp  = fn (int $v) => 'Rp '.number_format($v, 0, ',', '.');

    // Hitungan untuk kartu ringkasan
    $totalPending = array_sum($counts);
    $lateCount = $items->filter(fn ($item) => $isLate($item))->count();
@endphp

<x-asm-layout title="Approval" :flash="false">
    <x-page-header label="PERSETUJUAN" title="Approval" subtitle="Kotak masuk semua dokumen yang menunggu persetujuan Anda." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        @unless ($hasAreas)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Anda belum ditugaskan ke area mana pun. Hubungi Master.
            </p>
        @endunless

        {{-- Tanpa area: jenis yang terikat area kosong, cuti & absen Sales bawahan tetap tampil. --}}
            {{-- Kartu statistik: ringkasan + per jenis (klik = filter jenis) --}}
            <section class="grid grid-cols-2 gap-4">
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total Menunggu</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($totalPending) }}</p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Lewat 1 Hari</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($lateCount) }}</p>
                </div>
            </section>
            <section aria-label="Menunggu per jenis" class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                @foreach ($typeLabels as $key => $label)
                    @php $active = $filters['type'] === $key; @endphp
                    <a href="{{ route('asm.approval.index', $active ? [] : ['jenis' => $key]) }}"
                       @if ($active) aria-current="true" @endif
                       class="{{ $card }} block p-3 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:hover:border-blue-700 {{ $active ? 'ring-2 ring-blue-600 dark:ring-blue-500' : '' }}">
                        <p class="text-xs leading-tight text-slate-500 dark:text-slate-400">{{ $label }}</p>
                        <p class="mt-1 text-xl font-bold tabular-nums {{ ($counts[$key] ?? 0) > 0 ? 'text-slate-900 dark:text-slate-100' : 'text-slate-400 dark:text-slate-500' }}">{{ $num($counts[$key] ?? 0) }}</p>
                    </a>
                @endforeach
            </section>

            {{-- Filter --}}
            <section class="{{ $card }} p-5">
                <form method="get" action="{{ route('asm.approval.index') }}" class="space-y-4" x-data="{ autoSubmit(el) { el.form.submit(); } }">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <div>
                            <label for="dari" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Dari</label>
                            <input type="date" name="dari" id="dari" value="{{ $filters['dari'] ?? '' }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        </div>
                        <div>
                            <label for="sampai" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sampai</label>
                            <input type="date" name="sampai" id="sampai" value="{{ $filters['sampai'] ?? '' }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        </div>
                        <div>
                            <label for="sales" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</label>
                            <select name="sales" id="sales" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                <option value="">Semua Sales</option>
                                @foreach ($salesOptions as $s)
                                    <option value="{{ $s->id }}" @selected($filters['sales'] == $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="jenis" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Jenis</label>
                            <select name="jenis" id="jenis" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                <option value="">Semua Jenis</option>
                                @foreach ($typeLabels as $key => $label)
                                    <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="q" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Cari</label>
                            <input type="search" name="q" id="q" value="{{ $filters['q'] }}" placeholder="No. / outlet" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400">
                        </div>
                    </div>
                </form>
            </section>

            {{-- Daftar --}}
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Daftar Pengajuan</h2>
                </div>

                @if ($items->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada pengajuan yang menunggu persetujuan.</p>
                @else
                    {{-- Desktop: tabel --}}
                    <div class="hidden overflow-x-auto lg:block">
                        <table class="w-full text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                <tr>
                                    <th class="px-5 py-3">Jenis</th>
                                    <th class="px-5 py-3">Nomor</th>
                                    <th class="px-5 py-3">Tanggal</th>
                                    <th class="px-5 py-3">Sales</th>
                                    <th class="px-5 py-3">Outlet</th>
                                    <th class="px-5 py-3 text-right">Nilai</th>
                                    <th class="w-12 px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($items as $item)
                                    @php $late = $isLate($item); @endphp
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                        <td class="px-5 py-3 font-semibold text-slate-900 dark:text-slate-100">{{ $item['type_label'] }}</td>
                                        <td class="px-5 py-3 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $item['number'] }}</td>
                                        <td class="px-5 py-3 tabular-nums {{ $late ? 'font-semibold text-red-700 dark:text-red-400' : 'text-slate-700 dark:text-slate-300' }}">
                                            {{ $dateLabel($item['submitted_at']) }}
                                        </td>
                                        <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $item['submitter'] }}</td>
                                        <td class="px-5 py-3">
                                            <span class="font-medium text-slate-900 dark:text-slate-100">{{ $item['outlet'] }}</span>
                                            @if ($item['outlet_code'])
                                                <span class="text-xs text-slate-500 dark:text-slate-400"> · {{ $item['outlet_code'] }}</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">
                                            {{ $item['value'] > 0 ? $rp($item['value']) : '-' }}
                                        </td>
                                        <td class="px-5 py-3">
                                            <a href="{{ $item['detail_url'] }}?from=approval" class="text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                                                <x-icon name="chevron-right" />
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Mobile: kartu --}}
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800 lg:hidden">
                        @foreach ($items as $item)
                            @php $late = $isLate($item); @endphp
                            <li class="px-5 py-4">
                                <a href="{{ $item['detail_url'] }}?from=approval" class="block space-y-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $item['type_label'] }}</span>
                                        @if ($item['value'] > 0)
                                            <span class="shrink-0 tabular-nums text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $rp($item['value']) }}</span>
                                        @endif
                                    </div>
                                    <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $item['number'] }}</p>
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $item['outlet'] }}</p>
                                    <p class="text-sm text-slate-600 dark:text-slate-400">
                                        {{ $item['submitter'] }} · {{ $dateLabel($item['submitted_at']) }}
                                    </p>
                                    @if ($late)
                                        <p class="text-sm font-semibold text-red-700 dark:text-red-400">Lewat 1 hari</p>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    {{-- Paginasi --}}
                    @if ($items->hasPages())
                        <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                            {{ $items->links() }}
                        </div>
                    @endif
                @endif
            </section>
    </x-page-overlap>
</x-asm-layout>
