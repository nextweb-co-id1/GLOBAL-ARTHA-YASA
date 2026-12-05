{{--
    Searchable Select Component (Alpine.js, NO jQuery/Select2)
    
    Dropdown dengan pencarian untuk memilih dari daftar panjang.
    Tampilan tertutup = input biasa. Dibuka = kolom search + daftar opsi.
    
    @param string $name - Input name attribute
    @param array $options - Opsi dalam format: ['value' => 'label'] atau grouped: ['Group' => ['value' => 'label']]
    @param string|null $selected - Nilai terpilih (untuk old() dan edit)
    @param string $placeholder - Placeholder text (default: "Pilih...")
    @param bool $required - Input wajib diisi (default: false)
    @param bool $disabled - Input disabled (default: false)
    @param string|null $id - Custom ID (default: auto dari $name)
    @param string|null $ariaDescribedby - aria-describedby attribute
    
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
    'placeholder' => 'Pilih...',
    'required' => false,
    'disabled' => false,
    'id' => null,
    'ariaDescribedby' => null,
])

@php
    $id = $id ?? $name;
    $selectedValue = old($name, $selected);
    
    // Flatten options untuk pencarian (handle grouped & flat)
    $flatOptions = [];
    $groups = [];
    
    foreach ($options as $key => $value) {
        if (is_array($value)) {
            // Grouped options
            $groups[$key] = array_keys($value);
            foreach ($value as $optValue => $optLabel) {
                $flatOptions[$optValue] = $optLabel;
            }
        } else {
            // Flat options
            $flatOptions[$key] = $value;
        }
    }
    
    // Cari label untuk nilai terpilih
    $selectedLabel = $selectedValue && isset($flatOptions[$selectedValue]) ? $flatOptions[$selectedValue] : '';
@endphp

<div x-data="{
        open: false,
        search: '',
        selected: @js($selectedValue),
        selectedLabel: @js($selectedLabel),
        highlightedIndex: -1,
        options: @js($flatOptions),
        groups: @js($groups),
        
        get filteredOptions() {
            if (this.search === '') return this.options;
            const query = this.search.toLowerCase();
            return Object.fromEntries(
                Object.entries(this.options).filter(([value, label]) => 
                    label.toLowerCase().includes(query)
                )
            );
        },
        
        get groupedFiltered() {
            const filtered = this.filteredOptions;
            if (Object.keys(this.groups).length === 0) {
                return { '': filtered };
            }
            
            const result = {};
            for (const [groupName, values] of Object.entries(this.groups)) {
                const groupItems = {};
                for (const val of values) {
                    if (filtered.hasOwnProperty(val)) {
                        groupItems[val] = filtered[val];
                    }
                }
                if (Object.keys(groupItems).length > 0) {
                    result[groupName] = groupItems;
                }
            }
            return result;
        },
        
        select(value, label) {
            this.selected = value;
            this.selectedLabel = label;
            this.open = false;
            this.search = '';
            this.highlightedIndex = -1;
            
            // Trigger native events AFTER value updated
            this.$nextTick(() => {
                const input = this.$refs.hiddenInput;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            // Dispatch Alpine event untuk filter-bar auto-submit
            this.$dispatch('searchable-select-change', { value: value });
        },
        
        clear() {
            this.selected = '';
            this.selectedLabel = '';
            this.$refs.hiddenInput.value = '';
            
            // Trigger native events AFTER value cleared
            this.$nextTick(() => {
                const input = this.$refs.hiddenInput;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            // Dispatch Alpine event untuk filter-bar auto-submit
            this.$dispatch('searchable-select-change', { value: '' });
        },
        
        toggle() {
            if (@js($disabled)) return;
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => this.$refs.searchInput?.focus());
            }
        },
        
        close() {
            this.open = false;
            this.search = '';
            this.highlightedIndex = -1;
        },
        
        handleKeydown(event) {
            if (!this.open) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    this.toggle();
                }
                return;
            }
            
            const items = Object.keys(this.filteredOptions);
            
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.highlightedIndex = Math.min(this.highlightedIndex + 1, items.length - 1);
                this.scrollToHighlighted();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.highlightedIndex = Math.max(this.highlightedIndex - 1, -1);
                this.scrollToHighlighted();
            } else if (event.key === 'Enter' && this.highlightedIndex >= 0) {
                event.preventDefault();
                const value = items[this.highlightedIndex];
                this.select(value, this.filteredOptions[value]);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
            }
        },
        
        scrollToHighlighted() {
            this.$nextTick(() => {
                const highlighted = this.$refs.listbox?.querySelector('[data-highlighted]');
                if (highlighted) {
                    highlighted.scrollIntoView({ block: 'nearest' });
                }
            });
        }
    }"
    x-on:keydown.escape.window="close()"
    x-on:click.outside="close()"
    class="relative">
    
    {{-- Hidden input dengan nilai sebenarnya --}}
    <input type="hidden"
           x-ref="hiddenInput"
           name="{{ $name }}"
           x-model="selected"
           @if($required) required @endif>
    
    {{-- Trigger button (tampilan seperti input) --}}
    <button type="button"
            id="{{ $id }}"
            x-ref="trigger"
            @click="toggle()"
            @keydown="handleKeydown"
            @if($disabled) disabled @endif
            {{ $attributes->merge(['class' => 'relative w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-left text-sm text-slate-900 shadow-sm transition-colors hover:border-slate-400 focus:border-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-700 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-slate-600 dark:focus:border-blue-500 dark:focus:ring-blue-500 dark:disabled:bg-slate-800 dark:disabled:text-slate-600']) }}
            :aria-expanded="open"
            aria-haspopup="listbox"
            @if($ariaDescribedby) aria-describedby="{{ $ariaDescribedby }}" @endif
            :title="selectedLabel"
            role="combobox">
        
        <span class="block truncate" x-text="selectedLabel || @js($placeholder)"></span>
        
        {{-- Chevron icon --}}
        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2">
            <svg class="h-5 w-5 text-slate-400 transition-transform" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </span>
        
        {{-- Clear button (jika tidak required dan ada value) --}}
        @if(!$required)
            <button type="button"
                    x-show="selected"
                    @click.stop="clear()"
                    class="absolute inset-y-0 right-8 flex items-center pr-2 hover:text-slate-700 dark:hover:text-slate-300"
                    aria-label="Hapus pilihan">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        @endif
    </button>
    
    {{-- Dropdown panel --}}
    <div x-show="open"
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-75"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="absolute z-50 mt-1 w-full rounded-lg border border-slate-300 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900"
         style="display: none">
        
        {{-- Search input --}}
        <div class="border-b border-slate-200 p-2 dark:border-slate-800">
            <div class="relative">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <input type="text"
                       x-ref="searchInput"
                       x-model="search"
                       @keydown="handleKeydown"
                       class="block w-full rounded-md border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder-slate-500 focus:border-blue-700 focus:outline-none focus:ring-1 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400 dark:focus:border-blue-500 dark:focus:ring-blue-500"
                       placeholder="Cari..."
                       autocomplete="off">
            </div>
        </div>
        
        {{-- Options list --}}
        <ul x-ref="listbox"
            role="listbox"
            class="max-h-[280px] overflow-y-auto overscroll-contain py-1"
            @keydown="handleKeydown">
            
            <template x-if="Object.keys(filteredOptions).length === 0">
                <li class="px-3 py-2 text-sm text-slate-500 dark:text-slate-400">Tidak ditemukan</li>
            </template>
            
            <template x-for="(groupItems, groupName) in groupedFiltered" :key="groupName">
                <li>
                    {{-- Group label --}}
                    <div x-show="groupName !== ''" class="px-3 py-2 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400" x-text="groupName"></div>
                    
                    {{-- Group items --}}
                    <ul>
                        <template x-for="([value, label], index) in Object.entries(groupItems)" :key="value">
                            <li @click="select(value, label)"
                                :data-highlighted="highlightedIndex === Object.keys(filteredOptions).indexOf(value) ? '' : null"
                                :class="{
                                    'bg-blue-50 dark:bg-blue-500/10': highlightedIndex === Object.keys(filteredOptions).indexOf(value),
                                    'bg-blue-100 dark:bg-blue-500/20': selected === value
                                }"
                                class="relative cursor-pointer select-none px-3 py-2 hover:bg-slate-50 dark:hover:bg-slate-800 min-h-[44px] flex items-center"
                                role="option">
                                
                                {{-- Checkmark for selected --}}
                                <span x-show="selected === value" class="absolute right-3 text-blue-800 dark:text-blue-400">
                                    <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                    </svg>
                                </span>
                                
                                {{-- Label dengan highlight search term - tidak di-truncate, biarkan wrap --}}
                                <span class="block break-words pr-8 text-sm text-slate-900 dark:text-slate-100" :title="label">
                                    <template x-if="search !== ''">
                                        <span x-html="label.replace(new RegExp('(' + search + ')', 'gi'), '<strong>$1</strong>')"></span>
                                    </template>
                                    <template x-if="search === ''">
                                        <span x-text="label"></span>
                                    </template>
                                </span>
                            </li>
                        </template>
                    </ul>
                </li>
            </template>
        </ul>
    </div>
</div>
