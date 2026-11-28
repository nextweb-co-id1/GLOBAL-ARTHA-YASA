{{-- Pengalih tampilan Tagging Map master: Outlet | Sharelive Pengguna (di dalam band header). --}}
@php
    $views = [
        ['route' => 'master.tagging-map.index', 'label' => 'Outlet'],
        ['route' => 'master.tagging-map.live', 'label' => 'Sharelive Pengguna'],
    ];
@endphp
<nav class="mt-4" aria-label="Tampilan Tagging Map">
    <ul class="inline-flex gap-1 rounded-lg bg-white/10 p-1 dark:bg-slate-800">
        @foreach ($views as $view)
            @php $current = request()->routeIs($view['route']); @endphp
            <li>
                <a href="{{ route($view['route']) }}" @if ($current) aria-current="page" @endif
                   class="inline-flex h-9 items-center rounded-md px-3 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-white {{ $current ? 'bg-white text-blue-900 dark:bg-slate-700 dark:text-white' : 'text-blue-100 hover:bg-white/10 hover:text-white dark:text-slate-300 dark:hover:bg-slate-700/60' }}">{{ $view['label'] }}</a>
            </li>
        @endforeach
    </ul>
</nav>
