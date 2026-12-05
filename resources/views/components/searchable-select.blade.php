{{--
    Searchable Select Component (Alpine.js, NO jQuery/Select2)

    Dropdown dengan pencarian untuk memilih dari daftar panjang.
    Tampilan tertutup = input biasa. Dibuka = kolom search + daftar opsi.

    @param string $name - Input name attribute
    @param array $options - Opsi dalam format: ['value' => 'label'] atau grouped: ['Group' => ['value' => 'label']]
    @param string|null $selected - Nilai terpilih (untuk old() dan edit). Alias: $value
    @param string $placeholder - Placeholder text (default: "Pilih...")
    @param string $emptyText - Teks bila pencarian tidak menemukan opsi (default: "Tidak ditemukan")
    @param bool $required - Input wajib diisi (default: false)
    @param bool $disabled - Input disabled (default: false)
    @param string|null $id - Custom ID (default: auto dari $name)
    @param string|null $ariaDescribedby - aria-describedby attribute

    Event (semua bubbles: true, dikirim dari input hidden SETELAH nilainya diperbarui):
    - 'input' dan 'change' native  → dipakai <x-filter-bar> untuk langsung memfilter.
    - 'searchable-select:change'   → detail: { name, value, label }.
    Di form biasa event ini tidak men-submit apa pun.
    Saat form di-reset (form.reset()), pilihan dikosongkan (nilai & tampilan).

    Usage:
    <x-searchable-select
        name="payment_provider"
        :options="$bankOptions"
        :selected="old('payment_provider', $user->payment_provider)"
        placeholder="Pilih bank / e-wallet"
        :required="false"
    />
--}}

@props([
    'name',
    'options' => [],
    'selected' => null,
    'value' => null,
    'placeholder' => 'Pilih...',
    'emptyText' => 'Tidak ditemukan',
    'required' => false,
    'disabled' => false,
    'id' => null,
    'ariaDescribedby' => null,
])

@php
    $id = $id ?? $name;
    $selectedValue = (string) old($name, $selected ?? $value ?? '');

    // Daftar opsi berurutan: [{ value, label, group }]. Sengaja array (bukan object JS),
    // karena object JS mengurutkan ulang kunci numerik (mis. id area) dan urutan nama hilang.
    $items = [];
    $selectedLabel = '';

    foreach ($options as $key => $option) {
        if (is_iterable($option)) {
            foreach ($option as $optValue => $optLabel) {
                $items[] = ['value' => (string) $optValue, 'label' => (string) $optLabel, 'group' => (string) $key];
            }
        } else {
            $items[] = ['value' => (string) $key, 'label' => (string) $option, 'group' => ''];
        }
    }

    foreach ($items as $item) {
        if ($selectedValue !== '' && $item['value'] === $selectedValue) {
            $selectedLabel = $item['label'];
            break;
        }
    }

    if ($selectedLabel === '') {
        $selectedValue = '';
    }
@endphp

<div x-data="{
        open: false,
        search: '',
        selected: @js($selectedValue),
        selectedLabel: @js($selectedLabel),
        highlightedIndex: -1,
        items: @js($items),

        init() {
            const form = this.$el.closest('form');
            if (form) {
                form.addEventListener('reset', () => this.setValue('', '', false));
            }
        },

        get filtered() {
            const query = this.search.trim().toLowerCase();
            if (query === '') return this.items;
            return this.items.filter(item => item.label.toLowerCase().includes(query));
        },

        get grouped() {
            const result = [];
            this.filtered.forEach((item, index) => {
                let last = result[result.length - 1];
                if (! last || last.name !== item.group) {
                    last = { name: item.group, entries: [] };
                    result.push(last);
                }
                last.entries.push({ item, index });
            });
            return result;
        },

        {{-- [sebelum, cocok, sesudah] untuk menebalkan kata yang dicari (tanpa x-html). --}}
        parts(label) {
            const query = this.search.trim();
            const pos = query === '' ? -1 : label.toLowerCase().indexOf(query.toLowerCase());
            if (pos < 0) return [label, '', ''];
            return [label.slice(0, pos), label.slice(pos, pos + query.length), label.slice(pos + query.length)];
        },

        {{-- Set nilai input hidden lebih dulu, baru kirim event (mengubah .value lewat JS tidak memicu event). --}}
        setValue(value, label, notify = true) {
            const changed = this.selected !== value;
            this.selected = value;
            this.selectedLabel = label;
            const input = this.$refs.hiddenInput;
            input.value = value;
            if (! notify || ! changed) return;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.dispatchEvent(new CustomEvent('searchable-select:change', {
                bubbles: true,
                detail: { name: input.name, value, label },
            }));
        },

        select(item) {
            this.close();
            this.setValue(item.value, item.label);
            this.$refs.trigger.focus();
        },

        clear() {
            this.close();
            this.setValue('', '');
            this.$refs.trigger.focus();
        },

        toggle() {
            if (@js((bool) $disabled)) return;
            this.open ? this.close() : this.openPanel();
        },

        openPanel() {
            this.open = true;
            this.highlightedIndex = this.filtered.findIndex(item => item.value === this.selected);
            this.$nextTick(() => { this.$refs.searchInput?.focus(); this.scrollToHighlighted(); });
        },

        close() {
            this.open = false;
            this.search = '';
            this.highlightedIndex = -1;
        },

        handleKeydown(event) {
            if (! this.open) {
                if (['Enter', ' ', 'ArrowDown'].includes(event.key)) {
                    event.preventDefault();
                    this.openPanel();
                }
                return;
            }

            const count = this.filtered.length;

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.highlightedIndex = Math.min(this.highlightedIndex + 1, count - 1);
                this.scrollToHighlighted();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.highlightedIndex = Math.max(this.highlightedIndex - 1, 0);
                this.scrollToHighlighted();
            } else if (event.key === 'Enter') {
                {{-- Jangan biarkan Enter men-submit form saat panel terbuka. --}}
                event.preventDefault();
                if (this.highlightedIndex >= 0 && this.filtered[this.highlightedIndex]) {
                    this.select(this.filtered[this.highlightedIndex]);
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
                this.$refs.trigger.focus();
            }
        },

        scrollToHighlighted() {
            this.$nextTick(() => {
                this.$refs.listbox?.querySelector('[data-highlighted]')?.scrollIntoView({ block: 'nearest' });
            });
        },
    }"
    x-on:click.outside="close()"
    class="relative">

    {{-- Input hidden dengan nilai sebenarnya (data-searchable-select: dikenali <x-filter-bar>). --}}
    <input type="hidden"
           x-ref="hiddenInput"
           name="{{ $name }}"
           value="{{ $selectedValue }}"
           data-searchable-select
           @if($required) required @endif>

    <div {{ $attributes->only('class')->merge(['class' => 'relative']) }}>
        {{-- Trigger (tampilan seperti input) --}}
        <button type="button"
                id="{{ $id }}"
                x-ref="trigger"
                @click="toggle()"
                @keydown="handleKeydown"
                @if($disabled) disabled @endif
                {{ $attributes->except('class') }}
                class="relative flex h-11 w-full items-center rounded-lg border border-slate-300 bg-white py-2 pl-3 {{ $required ? 'pr-10' : 'pr-16' }} text-left text-sm text-slate-900 shadow-sm transition-colors hover:border-slate-400 focus:border-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-700 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-slate-600 dark:focus:border-blue-500 dark:focus:ring-blue-500 dark:disabled:bg-slate-800 dark:disabled:text-slate-600"
                :aria-expanded="open.toString()"
                aria-haspopup="listbox"
                aria-controls="{{ $id }}-listbox"
                @if($ariaDescribedby) aria-describedby="{{ $ariaDescribedby }}" @endif
                :title="selectedLabel || null"
                role="combobox">
            {{-- Kotak terpilih: boleh dipotong "...", nama lengkap di tooltip (title). --}}
            <span class="block min-w-0 flex-1 truncate"
                  :class="selectedLabel ? '' : 'text-slate-500 dark:text-slate-400'"
                  x-text="selectedLabel || @js($placeholder)">{{ $selectedLabel !== '' ? $selectedLabel : $placeholder }}</span>

            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2">
                <svg class="h-5 w-5 text-slate-400 transition-transform" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </span>
        </button>

        {{-- Tombol × (sibling, bukan di dalam <button> trigger: tombol bersarang tidak valid). --}}
        @if(! $required && ! $disabled)
            <button type="button"
                    x-show="selected !== ''"
                    @if($selectedValue === '') style="display: none" @endif
                    @click.stop="clear()"
                    class="absolute inset-y-0 right-8 flex items-center px-1 text-slate-400 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:hover:text-slate-300"
                    aria-label="Hapus pilihan">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        @endif
    </div>

    {{-- Panel dropdown --}}
    <div x-show="open"
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-75"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="absolute z-50 mt-1 w-full min-w-[14rem] rounded-lg border border-slate-300 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900"
         style="display: none">

        <div class="border-b border-slate-200 p-2 dark:border-slate-800">
            <div class="relative">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                {{-- Tanpa name: tidak ikut terkirim bersama form. --}}
                <input type="text"
                       x-ref="searchInput"
                       x-model="search"
                       @input="highlightedIndex = filtered.length ? 0 : -1"
                       @keydown="handleKeydown"
                       @change.stop
                       class="block w-full rounded-md border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder-slate-500 focus:border-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400 dark:focus:border-blue-500 dark:focus:ring-blue-500"
                       placeholder="Cari..."
                       aria-label="Cari opsi"
                       autocomplete="off">
            </div>
        </div>

        <ul x-ref="listbox"
            id="{{ $id }}-listbox"
            role="listbox"
            class="max-h-[280px] overflow-y-auto overscroll-contain py-1">

            <template x-if="filtered.length === 0">
                <li class="px-3 py-2 text-sm text-slate-500 dark:text-slate-400">{{ $emptyText }}</li>
            </template>

            <template x-for="group in grouped" :key="group.name">
                <li role="presentation">
                    <div x-show="group.name !== ''" class="px-3 py-2 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400" x-text="group.name"></div>
                    <ul role="presentation">
                        <template x-for="entry in group.entries" :key="entry.item.value">
                            <li @click="select(entry.item)"
                                @mouseenter="highlightedIndex = entry.index"
                                :data-highlighted="highlightedIndex === entry.index ? '' : null"
                                :aria-selected="(selected === entry.item.value).toString()"
                                :class="{
                                    'bg-blue-50 dark:bg-blue-500/10': highlightedIndex === entry.index && selected !== entry.item.value,
                                    'bg-blue-100 dark:bg-blue-500/20': selected === entry.item.value,
                                }"
                                class="relative flex min-h-[44px] cursor-pointer select-none items-center px-3 py-2 hover:bg-slate-50 dark:hover:bg-slate-800"
                                role="option">
                                {{-- Nama panjang tidak dipotong: turun ke baris berikutnya; nama lengkap juga di tooltip. --}}
                                <span class="block min-w-0 whitespace-normal break-words pr-8 text-sm text-slate-900 dark:text-slate-100"
                                      :title="entry.item.label"><span x-text="parts(entry.item.label)[0]"></span><strong x-text="parts(entry.item.label)[1]"></strong><span x-text="parts(entry.item.label)[2]"></span></span>

                                <span x-show="selected === entry.item.value" class="absolute right-3 text-blue-800 dark:text-blue-400">
                                    <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                    </svg>
                                </span>
                            </li>
                        </template>
                    </ul>
                </li>
            </template>
        </ul>
    </div>
</div>
