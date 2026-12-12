{{--
    Pilih lampiran (maks. 3 file, JPG/PNG/PDF, maks. 2 MB per file) dengan daftar nama file
    dan tombol hapus sebelum dikirim. Daftar disinkronkan ke <input type="file" multiple> lewat
    DataTransfer, jadi form dikirim biasa (multipart). Server tetap memvalidasi ulang.
    Setiap perubahan mengirim event 'attachments-changed' { count } (dipakai tombol Kirim form balas).

    Variabel: $inputId (id unik), $compact (bool, tombol ringkas untuk form balas).
--}}
@php
    use App\Models\MessageAttachment;

    $compact ??= false;
    $accept = '.jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf';
    $btn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
@endphp

<div x-data="{
        files: [],
        error: '',
        max: {{ MessageAttachment::MAX_FILES }},
        maxBytes: {{ MessageAttachment::MAX_KB * 1024 }},
        allowed: @js(MessageAttachment::EXTENSIONS),
        add(list) {
            this.error = '';
            for (const file of list) {
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                if (! this.allowed.includes(ext)) { this.error = 'Lampiran harus berupa JPG, PNG, atau PDF.'; continue; }
                if (file.size > this.maxBytes) { this.error = 'Ukuran lampiran maksimal 2 MB per file.'; continue; }
                if (this.files.length >= this.max) { this.error = 'Lampiran maksimal ' + this.max + ' file.'; break; }
                this.files.push(file);
            }
            this.sync();
        },
        remove(index) {
            this.files.splice(index, 1);
            this.error = '';
            this.sync();
            this.$nextTick(() => this.$refs.pick?.focus());
        },
        sync() {
            this.$dispatch('attachments-changed', { count: this.files.length });
            const input = this.$refs.input;
            if (! input) return;
            try {
                const dt = new DataTransfer();
                this.files.forEach(f => dt.items.add(f));
                input.files = dt.files;
            } catch (e) {}
        },
        size(bytes) {
            return bytes >= 1048576 ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
        },
     }"
     x-on:reset.window="files = []; error = ''; $dispatch('attachments-changed', { count: 0 })"
     class="min-w-0">
    {{-- Input asli (tersembunyi): menampung file yang dikirim bersama form. --}}
    <input x-ref="input" id="{{ $inputId }}" type="file" name="attachments[]" multiple accept="{{ $accept }}" class="sr-only" tabindex="-1" aria-hidden="true">
    {{-- Pemilih file terpisah, supaya pilihan berikutnya ditambahkan (bukan mengganti). --}}
    <input x-ref="picker" type="file" multiple accept="{{ $accept }}" class="sr-only" tabindex="-1" aria-hidden="true"
           x-on:change="add([...$event.target.files]); $event.target.value = ''">

    <button type="button" x-ref="pick" class="{{ $btn }}" x-on:click="$refs.picker?.click()" x-bind:disabled="files.length >= max">
        {{ $compact ? 'Lampiran' : 'Pilih lampiran' }}
        <span class="ml-1 tabular-nums text-slate-500 dark:text-slate-400" x-show="files.length > 0" x-text="'(' + files.length + '/' + max + ')'"></span>
    </button>
    @unless ($compact)
        <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Maksimal {{ MessageAttachment::MAX_FILES }} file. {{ MessageAttachment::RULE_TEXT }}.</p>
    @endunless
    <p x-show="error" x-text="error" role="alert" class="mt-1.5 text-sm text-red-600 dark:text-red-400"></p>

    <ul x-show="files.length > 0" class="mt-2 space-y-1.5" aria-label="Lampiran dipilih">
        <template x-for="(file, index) in files" x-bind:key="file.name + file.size + index">
            <li class="flex min-w-0 items-center justify-between gap-3 rounded-md border border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
                <span class="min-w-0 truncate text-slate-700 dark:text-slate-300">
                    <span x-text="file.name"></span>
                    <span class="tabular-nums text-slate-500 dark:text-slate-400" x-text="'· ' + size(file.size)"></span>
                </span>
                <button type="button" x-on:click="remove(index)" x-bind:aria-label="'Hapus lampiran ' + file.name"
                        class="inline-flex min-h-[44px] shrink-0 items-center rounded px-1 text-sm font-medium text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 sm:min-h-0 dark:text-red-400">Hapus</button>
            </li>
        </template>
    </ul>
</div>
