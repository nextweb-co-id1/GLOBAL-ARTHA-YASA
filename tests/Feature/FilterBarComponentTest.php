<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * <x-filter-bar>: semua prop opsional (action, label, id) dan ID form unik per halaman.
 */
class FilterBarComponentTest extends TestCase
{
    public function test_renders_without_action_and_label(): void
    {
        $view = $this->blade('<x-filter-bar><input name="q"></x-filter-bar>');

        $view->assertSee('action="'.url()->current().'"', false)
            ->assertSee('aria-label="Filter"', false)
            ->assertSee('id="filter-form-', false)
            ->assertSee('name="q"', false);
    }

    public function test_explicit_id_is_used_by_form_and_mobile_toggle(): void
    {
        $view = $this->blade('<x-filter-bar id="my-filter" action="/x" label="Cari" mobile-toggle active :active-count="2"><input name="q"></x-filter-bar>');

        $view->assertSee('id="my-filter"', false)
            ->assertSee('aria-controls="my-filter"', false)
            ->assertSee('(2)')
            // Tanpa clear-url, link "Hapus filter" kembali ke action.
            ->assertSee('href="/x"', false);
    }

    public function test_two_filter_bars_with_same_or_empty_action_get_unique_ids(): void
    {
        $html = (string) $this->blade(
            '<x-filter-bar mobile-toggle><input name="a"></x-filter-bar>'
            .'<x-filter-bar mobile-toggle><input name="b"></x-filter-bar>'
            .'<x-filter-bar action="/same" label="X"></x-filter-bar>'
            .'<x-filter-bar action="/same" label="X"></x-filter-bar>'
        );

        preg_match_all('/<form[^>]*\sid="([^"]+)"/', $html, $forms);
        preg_match_all('/aria-controls="([^"]+)"/', $html, $controls);

        $this->assertCount(4, $forms[1]);
        $this->assertSame($forms[1], array_unique($forms[1]), 'ID form harus unik');
        // Tombol "Filter" mobile merujuk form miliknya sendiri.
        $this->assertSame(array_slice($forms[1], 0, 2), $controls[1]);
    }
}
