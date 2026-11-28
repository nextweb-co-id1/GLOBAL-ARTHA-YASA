{{--
    Export Laporan (master), semua area. Isi form di master.reports._sections (dipakai juga ASM).
    Laporan: Order, Piutang, Konsinyasi, Tugas, Visit, Map Visit, Stok. Daftar & kolom di config/reports.php.
    Variabel: lihat master.reports._sections; $routePrefix = 'master.reports'.
--}}
<x-master-layout title="Export Laporan" :flash="false">
    <x-page-header label="LAPORAN" title="Export Laporan" subtitle="Unduh laporan dalam format Excel (.xlsx)." />

    <x-page-overlap class="space-y-6">
        @include('master.reports._sections', ['allAreasText' => 'Semua area'])
    </x-page-overlap>
</x-master-layout>
