<?php

namespace App\Services;

use App\Models\AsmAreaRotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis rotasi area ASM. Semua perubahan dalam DB::transaction.
 *
 * - Satu area BOLEH dipegang lebih dari satu ASM pada tanggal yang sama.
 * - Satu ASM BOLEH memegang beberapa area sekaligus.
 * - Bentrok HANYA jika ASM sama + area sama + tanggal beririsan (tambah & ubah; saat ubah,
 *   rotasi itu sendiri tidak dihitung bentrok).
 * - Akan datang (terjadwal) & selesai: semua field boleh diubah (tanggal & aturan ASM tetap
 *   divalidasi), boleh dihapus.
 * - Berjalan: hanya tanggal selesai & catatan yang boleh diubah, bisa diakhiri, boleh dihapus.
 * - Hapus = soft delete (riwayat tetap di database, tidak dipakai AsmScope).
 *
 * Pelanggaran aturan dilempar sebagai ValidationException (field: asm_id / end_date), jadi
 * form menampilkan pesan di field terkait.
 */
class AsmRotationService
{
    /**
     * @param  array{asm_id: int|string, area_id: int|string, start_date: string, end_date?: ?string, notes?: ?string, end_previous?: bool}  $data
     */
    public function create(array $data, User $by): AsmAreaRotation
    {
        return DB::transaction(function () use ($data, $by) {
            $asmId = (int) $data['asm_id'];
            $areaId = (int) $data['area_id'];
            $start = $this->date($data['start_date']);
            $end = $this->date($data['end_date'] ?? null);

            $this->lockAsm($asmId);

            $conflicts = AsmAreaRotation::query()
                ->overlappingForAsm($asmId, $areaId, $start, $end)
                ->with(['asm:id,name,deleted_at', 'area:id,name'])
                ->orderBy('start_date')
                ->get();

            foreach ($conflicts as $conflict) {
                // "Akhiri rotasi sebelumnya": rotasi lama ASM ini DI AREA INI dipotong sehari sebelum
                // tanggal mulai baru. Hanya untuk rotasi yang dimulai SEBELUM tanggal mulai baru.
                $canEnd = ! empty($data['end_previous']) && $conflict->start_date->toDateString() < $start;

                if (! $canEnd) {
                    throw ValidationException::withMessages(['asm_id' => $this->conflictMessage($conflict)]);
                }

                $conflict->update([
                    'end_date' => CarbonImmutable::parse($start)->subDay()->toDateString(),
                    'ended_by' => $by->id,
                ]);
            }

            return AsmAreaRotation::create([
                'asm_id' => $asmId,
                'area_id' => $areaId,
                'start_date' => $start,
                'end_date' => $end,
                'notes' => $this->notes($data['notes'] ?? null),
                'created_by' => $by->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AsmAreaRotation $rotation, array $data): AsmAreaRotation
    {
        return DB::transaction(function () use ($rotation, $data) {
            $rotation = AsmAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);
            $end = $this->date($data['end_date'] ?? null);

            if ($rotation->isRunning()) {
                // Hanya tanggal selesai & catatan; ASM, area, tanggal mulai tetap.
                $asmId = $rotation->asm_id;
                $areaId = $rotation->area_id;
                $start = $rotation->start_date->toDateString();
                $values = ['end_date' => $end, 'notes' => $this->notes($data['notes'] ?? null)];
                $field = 'end_date';

                if ($end !== null && $end < $start) {
                    throw ValidationException::withMessages([
                        'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.AsmAreaRotation::formatDate($rotation->start_date).').',
                    ]);
                }
            } else {
                // Akan datang / selesai: semua field.
                $asmId = (int) $data['asm_id'];
                $areaId = (int) $data['area_id'];
                $start = $this->date($data['start_date']);
                $values = [
                    'asm_id' => $asmId,
                    'area_id' => $areaId,
                    'start_date' => $start,
                    'end_date' => $end,
                    'notes' => $this->notes($data['notes'] ?? null),
                ];
                $field = 'asm_id';
            }

            $this->lockAsm($asmId);

            $conflict = AsmAreaRotation::query()
                ->overlappingForAsm($asmId, $areaId, $start, $end, $rotation->id)
                ->with(['asm:id,name,deleted_at', 'area:id,name'])
                ->orderBy('start_date')
                ->first();

            if ($conflict) {
                throw ValidationException::withMessages([$field => $this->conflictMessage($conflict)]);
            }

            $rotation->update($values);

            return $rotation;
        });
    }

    /**
     * Akhiri rotasi berjalan. Tanggal selesai default hari ini; tidak boleh sebelum
     * tanggal mulai dan tidak boleh setelah hari ini.
     */
    public function end(AsmAreaRotation $rotation, ?string $endDate, User $by): AsmAreaRotation
    {
        return DB::transaction(function () use ($rotation, $endDate, $by) {
            $rotation = AsmAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if (! $rotation->isRunning()) {
                throw ValidationException::withMessages(['rotation' => 'Hanya rotasi yang sedang berjalan yang bisa diakhiri.']);
            }

            $today = AsmAreaRotation::today();
            $end = $this->date($endDate) ?? $today;

            if ($end < $rotation->start_date->toDateString()) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.AsmAreaRotation::formatDate($rotation->start_date).').',
                ]);
            }

            if ($end > $today) {
                throw ValidationException::withMessages(['end_date' => 'Tanggal selesai tidak boleh setelah hari ini.']);
            }

            $rotation->update(['end_date' => $end, 'ended_by' => $by->id]);

            return $rotation;
        });
    }

    /**
     * Hapus rotasi (semua status) = soft delete. Data tetap di database untuk riwayat.
     */
    public function delete(AsmAreaRotation $rotation): void
    {
        DB::transaction(function () use ($rotation) {
            AsmAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id)->delete();
        });
    }

    /**
     * "Suwanto sudah punya rotasi di area Mojosari pada 1 Nov 2026 – sekarang. Satu ASM tidak
     * boleh punya dua rotasi di area yang sama dengan tanggal beririsan."
     */
    public function conflictMessage(AsmAreaRotation $conflict): string
    {
        return "{$conflict->asm?->name} sudah punya rotasi di area {$conflict->area?->name} pada {$conflict->period_label}. "
            .'Satu ASM tidak boleh punya dua rotasi di area yang sama dengan tanggal beririsan.';
    }

    /**
     * Kunci baris rotasi ASM ini (cegah dua permintaan bersamaan lolos cek bentrok).
     */
    private function lockAsm(int $asmId): void
    {
        AsmAreaRotation::query()->where('asm_id', $asmId)->lockForUpdate()->get(['id']);
    }

    private function date(mixed $value): ?string
    {
        return blank($value) ? null : CarbonImmutable::parse((string) $value)->toDateString();
    }

    private function notes(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
