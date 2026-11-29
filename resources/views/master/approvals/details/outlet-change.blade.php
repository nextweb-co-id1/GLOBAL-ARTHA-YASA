{{--
    Detail pengajuan perubahan data outlet. $subject = OutletChangeRequest, $detail: rows, location, photo.
    "Sebelum" = nilai outlet SAAT INI (yang akan ditimpa); bila berbeda dari nilai saat diajukan,
    baris diberi catatan dan $approvalWarning (dari controller) mewajibkan centang konfirmasi.
--}}
@php
    use App\Enums\OutletType;
    use App\Models\Attendance;

    $outlet = $subject->outlet;
    // Nilai untuk tampilan (tipe -> label).
    $show = fn (string $field, ?string $v) => $v === null ? '-' : ($field === 'type' ? (OutletType::tryFrom($v)?->label() ?? $v) : $v);
    $th = 'px-3 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $driftNote = 'mt-1 block text-xs font-normal text-amber-700 dark:text-amber-400';
    $mapLink = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300';
    $location = $detail['location'];
    $photo = $detail['photo'] ?? null;
    $anyDrift = $subject->isPending() && collect($detail['rows'])->contains('drifted', true);
    $mapUrl = fn (?array $p) => $p && $p['lat'] !== null && $p['lng'] !== null ? Attendance::mapUrl((float) $p['lat'], (float) $p['lng']) : null;
@endphp

{{-- Info outlet --}}
<section aria-labelledby="detail-outlet" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-outlet" class="{{ $cardTitle }}">Outlet</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">Kode</dt><dd class="{{ $dd }}">{{ $outlet?->code ?? '-' }}</dd></div>
        <div>
            <dt class="{{ $dt }}">Nama</dt>
            <dd class="{{ $dd }}">
                @if ($outlet && ! $outlet->trashed())
                    <a href="{{ route('master.outlets.show', $outlet) }}" class="{{ $mapLink }}">{{ $outlet->name }}</a>
                @else
                    {{ $outlet?->name ?? '-' }} <span class="font-normal {{ $muted }}">(dihapus)</span>
                @endif
            </dd>
        </div>
        <div><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $outlet?->area?->name ?? '-' }}</dd></div>
    </dl>
</section>

{{-- Perubahan --}}
<section aria-labelledby="detail-changes" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-changes" class="{{ $cardTitle }}">Data yang diubah</h2>
        <p class="mt-0.5 text-sm {{ $muted }}">{{ count($detail['rows']) + ($photo ? 1 : 0) }} data diubah.</p>
    </div>

    @if ($anyDrift)
        <div role="alert" data-testid="drift-warning" class="border-b border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
            <p class="font-semibold">Data outlet sudah berubah sejak diajukan</p>
            <p class="mt-0.5">Kolom "Sebelum" menampilkan data outlet saat ini. Periksa lagi sebelum menyetujui; persetujuan meminta konfirmasi tambahan.</p>
        </div>
    @endif

    {{-- Desktop: tabel --}}
    <div class="hidden md:block">
        <table class="w-full table-fixed text-left text-sm" data-testid="changes-table">
            <thead>
                <tr class="border-b border-slate-200 dark:border-slate-800">
                    <th scope="col" class="{{ $th }} w-1/4 pl-5">Data</th>
                    <th scope="col" class="{{ $th }}">Sebelum</th>
                    <th scope="col" class="{{ $th }} pr-5">Sesudah</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($detail['rows'] as $row)
                    <tr class="align-top">
                        <th scope="row" class="py-3 pl-5 pr-3 font-medium text-slate-700 dark:text-slate-300">{{ $row['label'] }}</th>
                        <td class="break-words px-3 py-3 text-slate-700 dark:text-slate-300">
                            {{ $show($row['field'], $row['current']) }}
                            @if ($subject->isPending() && $row['drifted'])
                                <span class="{{ $driftNote }}">Data ini sudah berubah sejak diajukan.</span>
                                <span class="mt-0.5 block text-xs font-normal {{ $muted }}">Saat diajukan: {{ $show($row['field'], $row['old']) }}</span>
                            @endif
                        </td>
                        <td class="break-words py-3 pl-3 pr-5 font-semibold text-slate-900 dark:text-slate-100">{{ $show($row['field'], $row['new']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Mobile: daftar bertumpuk --}}
    <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
        @foreach ($detail['rows'] as $row)
            <li class="px-5 py-3 text-sm">
                <p class="font-medium text-slate-700 dark:text-slate-300">{{ $row['label'] }}</p>
                <p class="mt-1 break-words text-slate-600 dark:text-slate-400"><span class="{{ $muted }}">Sebelum:</span> {{ $show($row['field'], $row['current']) }}</p>
                @if ($subject->isPending() && $row['drifted'])
                    <span class="{{ $driftNote }}">Data ini sudah berubah sejak diajukan.</span>
                    <span class="mt-0.5 block text-xs {{ $muted }}">Saat diajukan: {{ $show($row['field'], $row['old']) }}</span>
                @endif
                <p class="mt-1 break-words font-semibold text-slate-900 dark:text-slate-100"><span class="font-normal {{ $muted }}">Sesudah:</span> {{ $show($row['field'], $row['new']) }}</p>
            </li>
        @endforeach
    </ul>

    @if ($location)
        <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
            <p class="flex flex-wrap gap-x-4 text-sm">
                @if ($mapUrl($location['old']))
                    <a href="{{ $mapUrl($location['old']) }}" target="_blank" rel="noopener" class="{{ $mapLink }} inline-flex min-h-[44px] items-center sm:min-h-0">Lokasi lama</a>
                @else
                    <span class="{{ $muted }}">Lokasi lama belum ada</span>
                @endif
                @if ($mapUrl($location['new']))
                    <a href="{{ $mapUrl($location['new']) }}" target="_blank" rel="noopener" class="{{ $mapLink }} inline-flex min-h-[44px] items-center sm:min-h-0">Lokasi baru</a>
                @endif
            </p>
            @if ($mapUrl($location['new']) || $mapUrl($location['old']))
                {{-- Peta dua titik (Leaflet); iframe titik baru tampil selama/jika Leaflet tidak termuat. --}}
                <div x-data="changeMap(@js(['old' => $location['old'], 'new' => $location['new']]))" data-testid="change-map"
                     class="relative mt-3 h-60 overflow-hidden rounded-lg border border-slate-200 lg:h-72 dark:border-slate-800">
                    <div x-ref="map" class="absolute inset-0" x-show="ready" role="img"
                         aria-label="Peta lokasi lama (abu-abu) dan lokasi baru (biru) {{ $outlet?->name }}"></div>
                    @if ($mapUrl($location['new']))
                        <div x-show="! ready" class="absolute inset-0">
                            <x-google-map-embed :lat="$location['new']['lat']" :lng="$location['new']['lng']" :label="'Lokasi baru '.($outlet?->name ?? 'outlet')" class="block h-full w-full" />
                        </div>
                    @endif
                </div>
                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs {{ $muted }}">
                    <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-full bg-slate-400" aria-hidden="true"></span>Titik lama</span>
                    <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-full bg-blue-700" aria-hidden="true"></span>Titik baru</span>
                </p>
            @endif
        </div>
    @endif

    @if ($photo)
        <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Foto tampak depan</h3>
            <div class="mt-3 grid grid-cols-2 gap-3" data-testid="photo-compare">
                <figure>
                    <figcaption class="mb-1.5 text-xs font-medium {{ $muted }}">{{ $subject->isPending() ? 'Sebelum' : 'Foto outlet saat ini' }}</figcaption>
                    @if ($photo['old'])
                        <a href="{{ $photo['old'] }}" target="_blank" rel="noopener" class="block rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700">
                            <img src="{{ $photo['old'] }}" alt="Foto outlet {{ $outlet?->name }} saat ini" loading="lazy"
                                 class="aspect-[4/3] w-full rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                        </a>
                    @else
                        <div class="flex aspect-[4/3] w-full items-center justify-center rounded-lg border border-dashed border-slate-300 text-xs {{ $muted }} dark:border-slate-700">Belum ada foto</div>
                    @endif
                </figure>
                <figure>
                    <figcaption class="mb-1.5 text-xs font-medium {{ $muted }}">{{ $subject->isPending() ? 'Sesudah' : 'Foto yang diajukan' }}</figcaption>
                    <a href="{{ $photo['new'] }}" target="_blank" rel="noopener" class="block rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700">
                        <img src="{{ $photo['new'] }}" alt="Foto baru yang diajukan untuk {{ $outlet?->name }}" loading="lazy"
                             class="aspect-[4/3] w-full rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                    </a>
                </figure>
            </div>
        </div>
    @endif

    <dl class="{{ $dl }} border-t border-slate-200 dark:border-slate-800">
        <div class="sm:col-span-2"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $subject->reason ?: '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Diajukan oleh</dt><dd class="{{ $dd }}">{{ $subject->submitter?->name ?? '-' }}
            @if ($subject->submitter)<span class="font-normal {{ $muted }}">({{ $subject->submitter->roleLabel() }}) · {{ $dateTime($subject->created_at) }}</span>@endif</dd></div>
    </dl>
</section>
