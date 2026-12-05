{{--
    Kolom cari untuk <x-filter-bar>. Harus berada di dalam <x-filter-bar> (memakai submit() miliknya).

    - Kirim otomatis 500 ms setelah berhenti mengetik, atau saat Enter.
    - Setelah halaman dimuat ulang karena pencarian, kursor kembali ke kolom ini (di akhir teks).
      Fokus hanya dikembalikan bila pencarian yang memicu muat ulang, supaya keyboard HP
      tidak muncul sendiri setelah memilih Area/Status.
    - Teks yang masih diketik saat halaman sedang dimuat ulang tidak hilang: disimpan sebentar
      di sessionStorage (maks. 10 detik), dipulihkan, lalu dicari lagi.

    Di <x-filter-bar client>: tanpa sessionStorage; mencari 500 ms setelah berhenti mengetik / Enter.

    Props: name (default "q"), value, label (default "Cari"), placeholder, id.
--}}
@props([
    'name' => 'q',
    'value' => '',
    'label' => 'Cari',
    'placeholder' => null,
    'id' => null,
])

@php
    $id ??= 'filter-'.$name;
@endphp

<div {{ $attributes->merge(['class' => 'min-w-0']) }}
     x-data="{
         initial: @js((string) $value),
         key: 'filter-search:' + location.pathname + ':' + @js($name),
         remember() {
             if (! this.$refs.input || this.$el.closest('form')?.hasAttribute('data-filter-client')) return;
             try { sessionStorage.setItem(this.key, JSON.stringify({ v: this.$refs.input.value, t: Date.now(), focus: true })); } catch (e) {}
         },
         init() {
             const input = this.$refs.input;
             if (! input) return;
             let saved = null;
             try {
                 saved = JSON.parse(sessionStorage.getItem(this.key) || 'null');
                 sessionStorage.removeItem(this.key);
             } catch (e) {}
             const fresh = saved && Date.now() - saved.t < 10000;
             if (fresh && saved.v !== input.value) {
                 {{-- Teks diketik saat halaman sedang dimuat ulang: pulihkan lalu cari lagi. --}}
                 input.value = saved.v;
                 setTimeout(() => this.search(), 500);
             }
             if (fresh && saved.focus && input.value !== '') {
                 input.focus();
                 const end = input.value.length;
                 try { input.setSelectionRange(end, end); } catch (e) {}
             }
         },
         search() {
             if (! this.$refs.input) return;
             {{-- <x-filter-bar client>: tidak ada muat ulang halaman, jadi tak perlu sessionStorage. --}}
             if (this.$el.closest('form')?.hasAttribute('data-filter-client')) {
                 if (this.$refs.input.value === this.initial) return;
                 this.initial = this.$refs.input.value;
                 this.submit();
                 return;
             }
             if (this.$refs.input.value === this.initial) {
                 try { sessionStorage.removeItem(this.key); } catch (e) {}
                 return;
             }
             this.remember();
             this.submit();
         },
     }">
    <x-input-label :for="$id" :value="$label" />
    <x-text-input x-ref="input" :id="$id" type="search" :name="$name" :value="$value"
                  class="mt-1.5 block h-11 w-full"
                  :placeholder="$placeholder" autocomplete="off" enterkeyhint="search"
                  x-on:input="remember()"
                  x-on:input.debounce.500ms="search()"
                  x-on:keydown.enter="remember()" />
</div>
