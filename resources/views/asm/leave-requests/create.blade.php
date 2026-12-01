{{-- Form pengajuan cuti/sakit/izin baru --}}
@php
    use App\Enums\LeaveType;
    use App\Services\AttendanceStatusService;
    use Carbon\CarbonImmutable;
    use Carbon\CarbonPeriod;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    $today = CarbonImmutable::now($tz)->toDateString();
    $minSickDate = CarbonImmutable::now($tz)->subDays(3)->toDateString();
@endphp

<x-asm-layout title="Buat Pengajuan" :flash="false">
    <x-page-header label="PENGAJUAN" title="Buat Pengajuan" subtitle="Ajukan cuti, sakit, atau izin kepada Master." />

    <x-page-overlap class="space-y-4">
        <section class="{{ $card }}" x-data="leaveForm()">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Form Pengajuan</h2>
            </div>

            <form method="POST" action="{{ route('asm.pengajuan.store') }}" enctype="multipart/form-data" class="space-y-6 p-5">
                @csrf

                {{-- Jenis --}}
                <div>
                    <label for="type" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                        Jenis <span class="text-red-600">*</span>
                    </label>
                    <select name="type" id="type" x-model="type" required
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('type') border-red-500 @enderror">
                        <option value="">Pilih jenis</option>
                        @foreach (LeaveType::cases() as $t)
                            <option value="{{ $t->value }}" @selected(old('type') === $t->value)>{{ $t->label() }}</option>
                        @endforeach
                    </select>
                    @error('type')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Tanggal mulai --}}
                <div>
                    <label for="start_date" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                        Tanggal Mulai <span class="text-red-600">*</span>
                    </label>
                    <input type="date" name="start_date" id="start_date" required
                           x-model="startDate"
                           :min="minDate"
                           value="{{ old('start_date') }}"
                           class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('start_date') border-red-500 @enderror">
                    @error('start_date')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Tanggal selesai --}}
                <div>
                    <label for="end_date" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                        Tanggal Selesai <span class="text-red-600">*</span>
                    </label>
                    <input type="date" name="end_date" id="end_date" required
                           x-model="endDate"
                           :min="startDate || minDate"
                           value="{{ old('end_date') }}"
                           class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('end_date') border-red-500 @enderror">
                    @error('end_date')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400" x-show="workDays > 0">
                        Jumlah hari kerja: <span class="font-semibold" x-text="workDays"></span>
                    </p>
                </div>

                {{-- Alasan --}}
                <div>
                    <label for="reason" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                        Alasan <span class="text-red-600">*</span>
                    </label>
                    <textarea name="reason" id="reason" rows="4" required maxlength="500"
                              class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('reason') border-red-500 @enderror">{{ old('reason') }}</textarea>
                    @error('reason')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @else
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Maksimal 500 karakter</p>
                    @enderror
                </div>

                {{-- Lampiran --}}
                <div x-data="{ preview: null }">
                    <label for="attachment" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                        Lampiran
                        <span class="text-red-600" x-show="type === 'sakit'">*</span>
                        <span class="text-slate-500" x-show="type !== 'sakit'">(Opsional)</span>
                    </label>
                    <input type="file" name="attachment" id="attachment"
                           accept=".jpg,.jpeg,.png,.pdf"
                           x-on:change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null"
                           class="mt-1 block w-full text-sm text-slate-500 file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-blue-700 hover:file:bg-blue-100 dark:text-slate-400 dark:file:bg-blue-950 dark:file:text-blue-400 @error('attachment') border-red-500 @enderror">
                    @error('attachment')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @else
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">JPG, PNG, atau PDF. Maksimal 2 MB</p>
                    @enderror
                    
                    {{-- Preview gambar --}}
                    <div x-show="preview && !preview.endsWith('.pdf')" class="mt-2">
                        <img :src="preview" alt="Preview" class="h-32 w-auto rounded-lg border border-slate-200 dark:border-slate-700">
                    </div>
                </div>

                {{-- Tombol --}}
                <div class="flex items-center gap-3 border-t border-slate-200 pt-6 dark:border-slate-800">
                    <button type="submit" x-bind:disabled="submitting"
                            class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-blue-600 dark:hover:bg-blue-700">
                        <span x-show="!submitting">Kirim Pengajuan</span>
                        <span x-show="submitting">Mengirim...</span>
                    </button>
                    <a href="{{ route('asm.pengajuan.index') }}" class="text-sm font-medium text-slate-700 hover:text-slate-900 dark:text-slate-300 dark:hover:text-slate-100">Batal</a>
                </div>
            </form>
        </section>
    </x-page-overlap>

    {{-- Script inline (layout tidak punya @stack('scripts')): harus terdefinisi sebelum Alpine (modul, deferred) jalan. --}}
    <script>
        function leaveForm() {
            return {
                type: '{{ old('type', '') }}',
                startDate: '{{ old('start_date', '') }}',
                endDate: '{{ old('end_date', '') }}',
                submitting: false,
                workDays: 0,
                workDaysConfig: @json(config('attendance.work_days')),
                
                get minDate() {
                    if (this.type === 'sakit') {
                        return '{{ $minSickDate }}';
                    }
                    return '{{ $today }}';
                },
                
                init() {
                    this.$watch('type', () => {
                        this.updateMinDate();
                        this.calculateWorkDays();
                    });
                    this.$watch('startDate', () => this.calculateWorkDays());
                    this.$watch('endDate', () => this.calculateWorkDays());
                    
                    this.calculateWorkDays();
                },
                
                updateMinDate() {
                    const startInput = document.getElementById('start_date');
                    if (startInput) {
                        startInput.setAttribute('min', this.minDate);
                    }
                },
                
                calculateWorkDays() {
                    if (!this.startDate || !this.endDate) {
                        this.workDays = 0;
                        return;
                    }
                    
                    const start = new Date(this.startDate);
                    const end = new Date(this.endDate);
                    
                    if (start > end) {
                        this.workDays = 0;
                        return;
                    }
                    
                    let count = 0;
                    for (let d = new Date(start); d <= end; d.setDate(d.getDate() + 1)) {
                        const dayOfWeek = d.getDay() === 0 ? 7 : d.getDay(); // Convert Sunday from 0 to 7
                        if (this.workDaysConfig.includes(dayOfWeek)) {
                            count++;
                        }
                    }
                    
                    this.workDays = count;
                }
            };
        }
    </script>

</x-asm-layout>
