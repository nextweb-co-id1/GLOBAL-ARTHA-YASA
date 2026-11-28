{{--
    Export Laporan Area (ASM): laporan yang sama dengan Export Laporan master (Order, Piutang, Konsinyasi,
    Tugas, Visit, Map Visit, Stok), dibatasi area ASM (AsmScope). Isi form di master.reports._sections.
    Variabel: lihat master.reports._sections; $routePrefix = 'asm.reports', $hasAreas, $areaLabel.
--}}
<x-asm-layout title="Export Laporan Area" :flash="false">
    <x-page-header label="LAPORAN" title="Export Laporan Area"
                   :subtitle="$hasAreas ? 'Unduh laporan area Anda ('.$areaLabel.') dalam format Excel (.xlsx).' : 'Unduh laporan area Anda dalam format Excel (.xlsx).'" />

    <x-page-overlap class="space-y-6">
        @if ($hasAreas)
            @include('master.reports._sections', ['allAreasText' => 'Semua area saya'])
        @else
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Anda belum ditugaskan ke area mana pun. Hubungi Master.
            </p>
        @endif
    </x-page-overlap>
</x-asm-layout>
