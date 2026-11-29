<?php

namespace App\Support;

use App\Models\Area;
use App\Models\User;
use App\Services\MasterDashboardService;
use Illuminate\Support\Collection;

/**
 * Batasan data panel ASM. SEMUA data di panel ASM wajib dibatasi lewat class ini.
 *
 * - areas()/areaIds(): area dari rotasi yang BERJALAN HARI INI (WIB) untuk ASM ini, lewat
 *   User::activeAreas(). Rotasi terjadwal/selesai tidak ikut.
 * - salesIds(): akun Sales operasional (aktif, approved, tidak terhapus) dengan asm_id = ASM ini.
 * - applyAreaScope(): batasi query ke area ASM ([] -> tanpa hasil).
 * - ensureArea(): 404 bila area bukan milik ASM (mis. diubah lewat URL).
 *
 * Hasil diingat per instance (buat sekali per request lewat AsmScope::for($user)).
 */
final class AsmScope
{
    /** @var Collection<int, Area>|null */
    private ?Collection $areas = null;

    /** @var list<int>|null */
    private ?array $salesIds = null;

    private function __construct(public readonly User $asm) {}

    public static function for(User $asm): self
    {
        return new self($asm);
    }

    /** @return Collection<int, Area> urut nama */
    public function areas(): Collection
    {
        // Satu sumber aturan rotasi: User::activeAreas() (rotasi yang berjalan hari ini, WIB).
        return $this->areas ??= $this->asm->activeAreas()
            ->orderBy('areas.name')
            ->get()
            ->unique('id')
            ->values();
    }

    /** @return list<int> */
    public function areaIds(): array
    {
        return $this->areas()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function hasAreas(): bool
    {
        return $this->areaIds() !== [];
    }

    /** "Kota Mojokerto, Sooko" (kosong bila belum ada area). */
    public function label(): string
    {
        return $this->areas()->pluck('name')->implode(', ');
    }

    /** @return list<int> */
    public function salesIds(): array
    {
        return $this->salesIds ??= User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $this->asm->id)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Batasi query (Eloquent / Query Builder) ke area ASM. Tanpa area -> tanpa hasil.
     *
     * @template TQuery
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function applyAreaScope($query, string $column = 'area_id')
    {
        return MasterDashboardService::whereAreas($query, $column, $this->areaIds());
    }

    public function owns(int|string|null $areaId): bool
    {
        return $areaId !== null && ctype_digit((string) $areaId) && in_array((int) $areaId, $this->areaIds(), true);
    }

    /** 404 bila area bukan milik ASM ini. */
    public function ensureArea(int|string|null $areaId): void
    {
        abort_unless($this->owns($areaId), 404);
    }
}
