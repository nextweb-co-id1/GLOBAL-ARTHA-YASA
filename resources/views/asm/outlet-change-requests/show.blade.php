{{--
    Detail pengajuan perubahan outlet.
    Variabel: $changeRequest, $rows, $location
--}}
@php
    use App\Enums\RequestStatus;
    use Carbon\CarbonImmutable;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    
    $dateTimeLabel = fn ($dt) => $dt instanceof \DateTimeInterface 
        ? CarbonImmutable::instance($dt)->setTimezone($tz)->locale('id')->isoFormat('D MMMM YYYY, HH:mm')
        : '-';
    
    $canCancel = $changeRequest->status === RequestStatus::Pending;
@endphp

<x-asm-layout title="Detail Pengajuan Outlet" :flash="false">
    <div class="mb-4">
        <a href="{{ route('asm.pengajuan.index', ['category' => 'outlet']) }}" class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 dark:text-slate-300 dark:hover:bg-slate-800">
            <x-icon name="arrow-left" class="size-5" />
            Kembali
        </a>
    </div>

    <x-page-header label="PENGAJUAN" title="Detail Pengajuan Outlet" subtitle="Detail pengajuan perubahan data outlet." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        {{-- Info Outlet --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $changeRequest->outlet?->name ?? 'Outlet Dihapus' }}</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $changeRequest->outlet?->code }} · {{ $changeRequest->outlet?->area?->name }}</p>
                        <p class="mt-1 text-sm font-semibold {{ $changeRequest->statusClass() }}">{{ $changeRequest->statusLabel() }}</p>
                    </div>
                    @if ($canCancel)
                        <button type="button" x-on:click="$dispatch('open-cancel-modal')"
                                class="rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950">
                            Batalkan
                        </button>
                    @endif
                </div>
            </div>

            <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                    <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Diajukan</dt>
                    <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $dateTimeLabel($changeRequest->created_at) }}</dd>
                </div>
                @if ($changeRequest->reason)
                    <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Alasan</dt>
                        <dd class="mt-1 whitespace-pre-line text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $changeRequest->reason }}</dd>
                    </div>
                @endif
                @if ($changeRequest->status !== RequestStatus::Pending)
                    <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                        <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Diputuskan</dt>
                        <dd class="mt-1 text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">
                            <div>{{ $dateTimeLabel($changeRequest->decided_at) }}</div>
                            @if ($changeRequest->decider)
                                <div class="mt-0.5 text-slate-600 dark:text-slate-400">oleh {{ $changeRequest->decider->name }}</div>
                            @endif
                        </dd>
                    </div>
                    @if ($changeRequest->status === RequestStatus::Rejected && $changeRequest->rejection_note)
                        <div class="px-5 py-4 sm:grid sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-slate-500 dark:text-slate-400">Catatan Penolakan</dt>
                            <dd class="mt-1 whitespace-pre-line text-sm text-slate-900 dark:text-slate-100 sm:col-span-2 sm:mt-0">{{ $changeRequest->rejection_note }}</dd>
                        </div>
                    @endif
                @endif
            </dl>
        </section>

        {{-- Perubahan Data --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Perubahan Data</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                        <tr>
                            <th class="px-5 py-3">Field</th>
                            <th class="px-5 py-3">Sebelum</th>
                            <th class="px-5 py-3">Sesudah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($rows as $row)
                            <tr>
                                <td class="px-5 py-3 font-medium text-slate-900 dark:text-slate-100">
                                    {{ $row['label'] }}
                                    @if ($row['drifted'] && $changeRequest->isPending())
                                        <span class="ml-2 inline-block rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-400">berubah</span>
                                        <span class="mt-1 block text-xs font-normal text-amber-700 dark:text-amber-400">Saat ini: {{ $row['field'] === 'type' ? (\App\Enums\OutletType::tryFrom((string) $row['current'])?->label() ?? $row['current'] ?? '-') : ($row['current'] ?? '-') }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-700 dark:text-slate-300">
                                    @if ($row['field'] === 'type')
                                        {{ \App\Enums\OutletType::tryFrom($row['old'])?->label() ?? $row['old'] ?? '-' }}
                                    @else
                                        {{ $row['old'] ?? '-' }}
                                    @endif
                                </td>
                                <td class="px-5 py-3 font-semibold text-blue-700 dark:text-blue-400">
                                    @if ($row['field'] === 'type')
                                        {{ \App\Enums\OutletType::tryFrom($row['new'])?->label() ?? $row['new'] ?? '-' }}
                                    @else
                                        {{ $row['new'] ?? '-' }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Peta Lokasi (jika koordinat berubah): komponen changeMap (resources/js/maps/change-map.js) --}}
        @if ($location)
            <section class="{{ $card }} p-5">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Lokasi (peta)</h2>
                <div x-data="changeMap(@js(['old' => $location['old'], 'new' => $location['new']]))"
                     class="relative mt-4 h-64 overflow-hidden rounded-lg bg-slate-100 dark:bg-slate-800">
                    <div x-ref="map" class="absolute inset-0" x-show="ready" role="img" aria-label="Peta lokasi lama (abu-abu) dan lokasi baru (biru)"></div>
                    <p x-show="! ready" class="absolute inset-0 flex items-center justify-center text-sm text-slate-500 dark:text-slate-400">Memuat peta...</p>
                </div>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="flex items-center gap-1.5 text-sm font-medium text-slate-700 dark:text-slate-300"><span class="inline-block size-2.5 rounded-full bg-slate-400" aria-hidden="true"></span>Lokasi Lama</p>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $location['old']['lat'] ?? '-' }}, {{ $location['old']['lng'] ?? '-' }}</p>
                    </div>
                    <div>
                        <p class="flex items-center gap-1.5 text-sm font-medium text-slate-700 dark:text-slate-300"><span class="inline-block size-2.5 rounded-full bg-blue-700" aria-hidden="true"></span>Lokasi Baru</p>
                        <p class="mt-1 font-semibold text-blue-700 dark:text-blue-400">{{ $location['new']['lat'] ?? '-' }}, {{ $location['new']['lng'] ?? '-' }}</p>
                    </div>
                </div>
            </section>
        @endif

        {{-- Foto baru yang diajukan (disk privat) --}}
        @if ($changeRequest->hasPhoto())
            <section class="{{ $card }} p-5">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto Tampak Depan</h2>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <figure>
                        <figcaption class="mb-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">Foto outlet saat ini</figcaption>
                        @if ($changeRequest->outlet?->photo_url)
                            <img src="{{ $changeRequest->outlet->photo_url }}" alt="Foto outlet saat ini" loading="lazy" class="aspect-[4/3] w-full rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                        @else
                            <div class="flex aspect-[4/3] w-full items-center justify-center rounded-lg border border-dashed border-slate-300 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">Belum ada foto</div>
                        @endif
                    </figure>
                    <figure>
                        <figcaption class="mb-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">Foto diajukan</figcaption>
                        <img src="{{ route('outlet-change-requests.photo', $changeRequest) }}" alt="Foto baru yang diajukan" loading="lazy" class="aspect-[4/3] w-full rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                    </figure>
                </div>
            </section>
        @endif
    </x-page-overlap>

    {{-- Modal Batalkan --}}
    @if ($canCancel)
        <div x-data="{ open: false }" x-on:open-cancel-modal.window="open = true" x-on:close.stop="open = false" x-on:keydown.escape.window="open = false"
             x-show="open" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
            <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                     x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                     x-on:click="open = false" class="fixed inset-0 bg-slate-500/75 transition-opacity dark:bg-slate-900/75"></div>

                <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>

                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200"
                     x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     class="inline-block transform overflow-hidden rounded-lg bg-white text-left align-bottom shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg sm:align-middle dark:bg-slate-900">
                    <form method="POST" action="{{ route('asm.pengajuan.outlet.cancel', $changeRequest) }}">
                        @csrf
                        <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4 dark:bg-slate-900">
                            <div class="sm:flex sm:items-start">
                                <div class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:size-10 dark:bg-red-900/20">
                                    <x-icon name="x-mark" class="size-6 text-red-600 dark:text-red-400" />
                                </div>
                                <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Batalkan Pengajuan</h3>
                                    <div class="mt-2">
                                        <p class="text-sm text-slate-500 dark:text-slate-400">
                                            Pengajuan perubahan outlet <span class="font-semibold">{{ $changeRequest->outlet?->name }}</span> akan dibatalkan dan tidak bisa diproses lagi.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="bg-slate-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6 dark:bg-slate-800">
                            <button type="submit" class="inline-flex w-full justify-center rounded-lg bg-red-700 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 sm:ml-3 sm:w-auto dark:bg-red-600 dark:hover:bg-red-700">
                                Batalkan Pengajuan
                            </button>
                            <button type="button" x-on:click="open = false" class="mt-3 inline-flex w-full justify-center rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 sm:mt-0 sm:w-auto dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700 dark:hover:bg-slate-800">
                                Batal
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</x-asm-layout>
