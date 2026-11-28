<?php

namespace App\Http\Controllers\Sales\Concerns;

use App\Enums\ConsignmentStatus;
use App\Http\Controllers\Sales\ConsignmentController;
use App\Models\ConsignmentDocument;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Helper bersama controller Konsinyasi Sales (Titip, Lapor, Retur, Pembayaran). Versi Sales dari
 * App\Http\Controllers\Asm\Concerns\ConsignmentContext: outlet dibatasi area kerja hari ini
 * (User::currentArea() lewat VisitService), kunjungan opsional (?visit / visit_id), filter riwayat.
 * Memakai $this->visits (VisitService) dari controller.
 */
trait ConsignmentContext
{
    public const NO_AREA_MESSAGE = 'Anda belum memiliki area kerja hari ini. Hubungi ASM Anda.';

    /** Area kerja Sales hari ini (rotasi berjalan, atau area akun), null bila belum ada. */
    protected function areaId(User $user): ?int
    {
        return $user->currentArea()?->id;
    }

    /** Outlet harus aktif & di area kerja Sales, selain itu 404. */
    protected function ensureOutlet(User $user, Outlet $outlet): void
    {
        abort_unless($this->visits->canVisit($user, $outlet), 404);
    }

    /** Redirect bila kunjungan sudah tidak berjalan: ke detail kunjungan (bila halaman Sales tersedia). */
    protected function visitEndedRedirect(Visit $visit): RedirectResponse
    {
        $url = Route::has('sales.visits.show')
            ? route('sales.visits.show', $visit)
            : route('sales.consignments.index');

        return redirect()->to($url)->with('error', 'Kunjungan ini sudah tidak berjalan.');
    }

    /**
     * ?visit={id} pada form: kunjungan berjalan milik user untuk outlet ini.
     * Bukan milik/outlet lain -> 404; sudah tidak berjalan -> redirect ke detail kunjungan.
     */
    protected function formVisit(Request $request, User $user, Outlet $outlet): Visit|RedirectResponse|null
    {
        if (! $request->filled('visit')) {
            return null;
        }

        $visit = $this->ownVisit($user, $request->query('visit'));
        abort_unless($visit->outlet_id === $outlet->id, 404);

        if (! $visit->isRunning()) {
            return $this->visitEndedRedirect($visit);
        }

        return $visit;
    }

    /** visit_id saat simpan (status berjalan dicek di ConsignmentService). */
    protected function storeVisit(Request $request, User $user, Outlet $outlet): ?Visit
    {
        if (! $request->filled('visit_id')) {
            return null;
        }

        $visit = $this->ownVisit($user, $request->input('visit_id'));
        abort_unless($visit->outlet_id === $outlet->id, 404);

        return $visit;
    }

    protected function ownVisit(User $user, mixed $id): Visit
    {
        abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);

        return Visit::query()->where('user_id', $user->id)->findOrFail((int) $id);
    }

    /** ?visit valid (angka) untuk diteruskan ke URL berikutnya, selain itu null. */
    protected function visitParam(Request $request): ?int
    {
        $v = $request->query('visit');

        return is_string($v) && ctype_digit($v) ? (int) $v : null;
    }

    /**
     * Data ringan untuk halaman pilih outlet (komponen Alpine visitStart).
     *
     * @param  Collection<int, Outlet>  $outlets  dengan relasi area
     * @param  callable(Outlet): string  $url
     * @param  (callable(Outlet): ?string)|null  $info
     */
    protected function pickerRows(Collection $outlets, callable $url, ?callable $info = null): Collection
    {
        return $outlets->map(fn (Outlet $o) => [
            'id' => $o->id,
            'code' => $o->code,
            'name' => $o->name,
            'address' => Str::limit((string) $o->address, 70),
            'area' => $o->area?->name,
            'lat' => $o->latitude !== null ? (float) $o->latitude : null,
            'lng' => $o->longitude !== null ? (float) $o->longitude : null,
            'info' => $info ? $info($o) : null,
            'url' => $url($o),
        ])->values();
    }

    /**
     * Pilih outlet untuk Lapor/Retur: outlet aktif di area kerja Sales yang punya stok konsinyasi > 0.
     *
     * @param  callable(Outlet): string  $url
     */
    protected function stockOutletRows(User $user, callable $url): Collection
    {
        $outlets = $this->visits->visitableOutlets($user)
            ->whereHas('consignmentStocks', fn ($q) => $q->where('quantity', '>', 0))
            ->withSum(['consignmentStocks as consigned_units' => fn ($q) => $q->where('quantity', '>', 0)], 'quantity')
            ->with('area:id,name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'latitude', 'longitude', 'area_id']);

        return $this->pickerRows(
            $outlets,
            $url,
            fn (Outlet $o) => 'Sisa titipan '.number_format((int) $o->consigned_units, 0, ',', '.').' unit',
        );
    }

    /** @return array{periode: string, q: string, status: string, outlet: string} */
    protected function filters(Request $request): array
    {
        $get = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';

        return [
            'periode' => array_key_exists($get('periode'), ConsignmentController::PERIODS) ? $get('periode') : ConsignmentController::DEFAULT_PERIOD,
            'q' => Str::limit($get('q'), 100, ''),
            'status' => in_array($get('status'), ConsignmentStatus::values(), true) ? $get('status') : '',
            'outlet' => ctype_digit($get('outlet')) ? $get('outlet') : '',
        ];
    }

    /** @return array{0: string, 1: string} */
    protected function periodRange(string $period): array
    {
        $today = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->startOfDay();

        [$from, $to] = match ($period) {
            'hari_ini' => [$today, $today],
            '7_hari' => [$today->subDays(6), $today],
            'bulan_lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };

        return [$from->toDateString(), $to->toDateString()];
    }
}
