<?php

namespace App\Support;

use App\Services\MasterDashboardService;

/**
 * Batas area untuk Export Laporan (master & ASM). Filter laporan (hasil *ReportService::filters())
 * membawa dua kunci:
 * - 'area'  : area yang dipilih di form (null = semua area yang boleh dilihat).
 * - 'scope' : daftar area yang boleh dilihat (null = semua area / master; list ASM dari AsmScope).
 *
 * Area terpilih selalu sudah divalidasi terhadap scope di MasterDashboardService::filters().
 */
final class ReportScope
{
    /**
     * Area efektif untuk query: area terpilih, atau seluruh scope (null = tanpa batas).
     *
     * @param  array<string, mixed>  $filters
     * @return list<int>|null
     */
    public static function areaIds(array $filters): ?array
    {
        if (($filters['area'] ?? null) !== null) {
            return [(int) $filters['area']];
        }

        return $filters['scope'] ?? null;
    }

    /**
     * Batasi query ke area efektif.
     *
     * @template TQuery
     *
     * @param  TQuery  $query
     * @param  array<string, mixed>  $filters
     * @return TQuery
     */
    public static function apply($query, string $column, array $filters)
    {
        return MasterDashboardService::whereAreas($query, $column, self::areaIds($filters));
    }

    /**
     * Batasi query ke scope saja (untuk daftar pilihan filter).
     *
     * @template TQuery
     *
     * @param  TQuery  $query
     * @param  list<int>|null  $scope
     * @return TQuery
     */
    public static function applyScope($query, string $column, ?array $scope)
    {
        return MasterDashboardService::whereAreas($query, $column, $scope);
    }

    /** Label area untuk sheet Info: area terpilih, area ASM, atau "Semua area". @param  array<string, mixed>  $filters */
    public static function areaLabel(array $filters): string
    {
        return $filters['area_name'] ?? $filters['scope_label'] ?? 'Semua area';
    }

    /**
     * Kunci scope untuk ditambahkan ke filter.
     *
     * @param  list<int>|null  $scope
     * @param  \Illuminate\Support\Collection<int, \App\Models\Area>  $areas  area dalam scope
     * @return array{scope: list<int>|null, scope_label: ?string}
     */
    public static function keys(?array $scope, \Illuminate\Support\Collection $areas): array
    {
        return [
            'scope' => $scope === null ? null : array_values(array_map('intval', $scope)),
            'scope_label' => $scope === null ? null : ($areas->isEmpty() ? 'Tanpa area' : $areas->pluck('name')->implode(', ')),
        ];
    }
}
