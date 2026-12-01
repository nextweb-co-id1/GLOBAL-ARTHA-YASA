{{-- Detail pengajuan akun Sales baru. $subject = App\Models\User (role sales). --}}
@php
    /** @var \App\Models\User $subject */
    $value = fn ($v) => filled($v) ? $v : null;
@endphp

<section aria-labelledby="detail-account" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-account" class="{{ $cardTitle }}">Data akun</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">Nama lengkap</dt><dd class="{{ $dd }}">{{ $subject->name }}</dd></div>
        <div><dt class="{{ $dt }}">Username</dt><dd class="{{ $dd }}">{{ '@'.$subject->username }}</dd></div>
        <div><dt class="{{ $dt }}">Nama panggilan</dt><dd class="{{ $dd }}">{{ $value($subject->nickname) ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Nomor HP</dt><dd class="{{ $dd }} tabular-nums">{{ $value($subject->phone) ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Email</dt><dd class="{{ $dd }}">{{ $value($subject->email) ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Role</dt><dd class="{{ $dd }}">{{ $subject->roleName() }}</dd></div>
    </dl>
</section>

<section aria-labelledby="detail-personal" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-personal" class="{{ $cardTitle }}">Data pribadi</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">NIK</dt><dd class="{{ $dd }} tabular-nums">{{ $subject->nik_masked ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Rekening</dt><dd class="{{ $dd }} tabular-nums">{{ $subject->bni_account_masked ? $subject->payment_provider_label.' · '.$subject->bni_account_masked : '-' }}@if ($subject->account_holder_name)<span class="block text-xs text-slate-500 dark:text-slate-400">a.n. {{ $subject->account_holder_name }}</span>@endif</dd></div>
    </dl>
</section>

<section aria-labelledby="detail-employment" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-employment" class="{{ $cardTitle }}">Kepegawaian</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $subject->area?->name ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Jabatan</dt><dd class="{{ $dd }}">{{ $value($subject->position) ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">ASM atasan</dt><dd class="{{ $dd }}">{{ $subject->asm?->name ?? '-' }}</dd></div>
        <div><dt class="{{ $dt }}">Dibuat oleh</dt><dd class="{{ $dd }}">{{ $subject->creator?->name ?? '-' }}
            @if ($subject->creator)<span class="font-normal {{ $muted }}">({{ $subject->creator->roleLabel() }})</span>@endif</dd></div>
        <div><dt class="{{ $dt }}">Tanggal bergabung</dt><dd class="{{ $dd }}">{{ $subject->joined_at ? $subject->joined_at->locale('id')->isoFormat('D MMM YYYY') : '-' }}</dd></div>
    </dl>
</section>
