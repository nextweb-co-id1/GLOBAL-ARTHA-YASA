<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Area extends Model
{
    /** @use HasFactory<\Database\Factories\AreaFactory> */
    use HasFactory;

    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Outlet (toko pelanggan) di area ini.
     */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    /**
     * Task kunjungan harian di area ini.
     */
    public function dailyTasks(): HasMany
    {
        return $this->hasMany(DailyTask::class);
    }

    /**
     * Saldo stok produk di area ini.
     */
    public function productStocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    /**
     * Rotasi ASM di area ini (semua periode).
     */
    public function asmRotations(): HasMany
    {
        return $this->hasMany(AsmAreaRotation::class);
    }

    /**
     * Area yang hari ini dipegang ASM yang masih bisa bekerja (aktif, disetujui, belum
     * dihapus) lewat rotasi yang berjalan. Dipakai halaman Area & Rotasi Area ASM supaya
     * hitungan "area tanpa ASM" selalu sama.
     */
    public function scopeCoveredToday(Builder $query): void
    {
        $query->whereHas('asmRotations', fn (Builder $r) => $r->running()
            ->whereHas('asm', fn (Builder $u) => $u->whereNull('users.deleted_at')->operational()));
    }

    public function scopeUncoveredToday(Builder $query): void
    {
        $query->whereDoesntHave('asmRotations', fn (Builder $r) => $r->running()
            ->whereHas('asm', fn (Builder $u) => $u->whereNull('users.deleted_at')->operational()));
    }

    /**
     * Semua ASM yang memegang area ini hari ini (rotasi berjalan, tidak terhapus).
     * Satu area BOLEH dipegang lebih dari satu ASM pada tanggal yang sama.
     * (Rotasi terhapus disaring otomatis: AsmAreaRotation memakai SoftDeletes.)
     */
    public function currentAsms(): HasManyThrough
    {
        $today = AsmAreaRotation::today();

        return $this->hasManyThrough(User::class, AsmAreaRotation::class, 'area_id', 'id', 'id', 'asm_id')
            ->whereDate('asm_area_rotations.start_date', '<=', $today)
            ->where(fn ($q) => $q->whereNull('asm_area_rotations.end_date')
                ->orWhereDate('asm_area_rotations.end_date', '>=', $today))
            ->orderBy('users.name');
    }
}

