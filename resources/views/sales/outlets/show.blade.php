{{-- Detail outlet (Sales): data, aksi kunjungi / ajukan perubahan, kunjungan saya, pengajuan perubahan. --}}
@php
    use App\Models\Attendance;
    use App\Models\OutletChangeRequest;

    $o = $outlet;
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $dt = 'text-sm text-slate-500 dark:text-slate-400';
    $dd = 'mt-0.5 font-semibold text-slate-900 dark:text-slate-100';
    $btn = 'inline-flex h-11 w-full items-center justify-center rounded-lg px-4 text-sm font-semibold sm:w-auto';
@endphp

<x-sales-layout :title="$o->name" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('sales.outlets.index')],
    ['label' => $o->code],
]" :flash="false">
    <x-page-header label="KUNJUNGAN" :title="$o->name" :subtitle="$o->code.' · '.($o->area?->name ?? '-')">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.outlets.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <section class="{{ $card }}">
            <div class="flex flex-col gap-5 p-5 sm:flex-row sm:p-6">
                @if ($o->photo_url)
                    <img src="{{ $o->photo_url }}" alt="Foto {{ $o->name }}" class="h-32 w-32 shrink-0 rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                @endif
                <dl class="grid min-w-0 flex-1 grid-cols-2 gap-x-6 gap-y-4 lg:grid-cols-3">
                    <div><dt class="{{ $dt }}">Status order</dt><dd class="{{ $dd }} {{ $o->order_status?->textClass() }}">{{ $o->order_status_label }}</dd></div>
                    <div><dt class="{{ $dt }}">Jumlah order</dt><dd class="{{ $dd }} tabular-nums">{{ $o->order_count }}</dd></div>
                    <div><dt class="{{ $dt }}">Tipe</dt><dd class="{{ $dd }}">{{ $o->type_label }}</dd></div>
                    <div><dt class="{{ $dt }}">Pemilik</dt><dd class="{{ $dd }}">{{ $o->owner_name ?: '-' }}</dd></div>
                    <div><dt class="{{ $dt }}">No HP</dt><dd class="{{ $dd }}">
                        @if ($o->phone)<a href="https://wa.me/{{ preg_replace('/^0/', '62', ltrim($o->phone, '+')) }}" target="_blank" rel="noopener" class="text-blue-700 hover:underline dark:text-blue-400">{{ $o->phone }}</a>@else - @endif
                    </dd></div>
                    <div><dt class="{{ $dt }}">Lokasi</dt><dd class="{{ $dd }}">
                        @if ($url = Attendance::mapUrl($o->latitude ? (float) $o->latitude : null, $o->longitude ? (float) $o->longitude : null))
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="text-blue-700 hover:underline dark:text-blue-400">Lihat peta</a>
                        @else <span class="text-amber-700 dark:text-amber-400">Belum ditandai</span> @endif
                    </dd></div>
                    <div class="col-span-2 lg:col-span-3"><dt class="{{ $dt }}">Alamat</dt><dd class="{{ $dd }} font-normal">{{ $o->address }}</dd></div>
                </dl>
            </div>
            <div class="flex flex-col gap-3 border-t border-slate-200 px-5 py-4 sm:flex-row sm:px-6 dark:border-slate-800">
                @if ($inArea && $o->is_active && Route::has('sales.visits.check-in'))
                    <a href="{{ route('sales.visits.check-in', $o) }}" class="{{ $btn }} bg-blue-800 text-white hover:bg-blue-900 dark:bg-blue-600 dark:hover:bg-blue-500">Kunjungi (check-in)</a>
                @endif
                @if ($hasPendingChange)
                    <p class="text-sm font-semibold text-amber-700 dark:text-amber-400 sm:self-center">Perubahan data sedang menunggu approval Master.</p>
                @else
                    <a href="{{ route('sales.outlets.change-request.edit', $o) }}" class="{{ $btn }} border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Ajukan perubahan data</a>
                @endif
            </div>
        </section>

        @if ($changeRequests->isNotEmpty())
            <section class="{{ $card }}">
                <h2 class="border-b border-slate-200 px-5 py-4 text-base font-semibold text-slate-900 sm:px-6 dark:border-slate-800 dark:text-slate-100">Pengajuan perubahan data</h2>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($changeRequests as $cr)
                        <li class="px-5 py-3 sm:px-6">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm text-slate-600 dark:text-slate-400">{{ $cr->submitter?->name }} · {{ $cr->created_at->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}</p>
                                <span class="text-sm font-bold {{ $cr->statusClass() }}">{{ $cr->statusLabel() }}</span>
                            </div>
                            <ul class="mt-1 text-sm text-slate-800 dark:text-slate-200">
                                @foreach ($cr->changeSet() as $field => $change)
                                    <li><span class="text-slate-500 dark:text-slate-400">{{ OutletChangeRequest::fieldLabel($field) }}:</span> {{ $change['old'] ?? '—' }} → <span class="font-semibold">{{ $change['new'] ?? '—' }}</span></li>
                                @endforeach
                            </ul>
                            @if ($cr->rejection_note)
                                <p class="mt-1 text-sm text-red-700 dark:text-red-400">Catatan: {{ $cr->rejection_note }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="{{ $card }}">
            <h2 class="border-b border-slate-200 px-5 py-4 text-base font-semibold text-slate-900 sm:px-6 dark:border-slate-800 dark:text-slate-100">Kunjungan saya</h2>
            @if ($visits->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-slate-500 dark:text-slate-400">Belum pernah dikunjungi.</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($visits as $v)
                        <li>
                            <a href="{{ Route::has('sales.visits.show') ? route('sales.visits.show', $v) : '#' }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50 sm:px-6 dark:hover:bg-slate-800/50">
                                <span class="text-sm text-slate-700 dark:text-slate-300">{{ $v->check_in_at->timezone('Asia/Jakarta')->locale('id')->isoFormat('ddd, D MMM YYYY') }} · {{ \App\Models\Visit::clock($v->check_in_at) }}</span>
                                <span class="text-sm font-bold {{ $v->result?->textClass() ?? 'text-blue-700 dark:text-blue-400' }}">{{ $v->result?->label() ?? $v->status_label }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
