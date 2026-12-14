<?php

namespace Database\Seeders;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitResult;
use App\Enums\VisitStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Seed comprehensive Task History data untuk testing:
 * - DailyTask dengan berbagai status (selesai, berjalan, dijadwalkan, terlewat, dibatalkan)
 * - Visit yang tertaut dengan task (completed visits)
 * - Visit di luar jadwal (unplanned visits tanpa daily_task_id)
 * - Data untuk 14 hari terakhir (2 minggu penuh)
 *
 * Jalankan manual setelah OutletSeeder:
 *   php artisan db:seed --class=TaskHistorySeeder
 *
 * Aman dijalankan ulang (akan menghapus data lama dulu).
 */
class TaskHistorySeeder extends Seeder
{
    private const TZ = 'Asia/Jakarta';
    
    private const DAYS_BACK = 14; // 2 minggu data
    
    private const TASKS_PER_SALES_PER_DAY = 5; // 5 task per sales per hari
    
    private const UNPLANNED_VISITS_PER_SALES_PER_DAY = 1; // 1 kunjungan spontan per sales per hari

    public function run(): void
    {
        $outletsByArea = Outlet::query()
            ->whereNotNull('area_id')
            ->orderBy('id')
            ->get(['id', 'area_id', 'name', 'code', 'latitude', 'longitude'])
            ->groupBy('area_id');

        if ($outletsByArea->isEmpty()) {
            $this->command?->warn('Belum ada outlet. Jalankan dulu: php artisan db:seed --class=OutletSeeder');
            return;
        }

        $sales = $this->ensureSalesAccounts($outletsByArea->keys()->all());
        if ($sales->isEmpty()) {
            return;
        }

        $this->command?->info("Membersihkan data Task History lama...");
        $this->cleanupOldData($sales);

        $this->command?->info("Membuat data Task History untuk {$sales->count()} sales, " . self::DAYS_BACK . " hari terakhir...");
        
        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $tasksCreated = 0;
        $visitsCreated = 0;
        $unplannedCreated = 0;

        // Loop untuk 14 hari terakhir
        for ($dayOffset = self::DAYS_BACK - 1; $dayOffset >= 0; $dayOffset--) {
            $day = $today->subDays($dayOffset);
            $isToday = $dayOffset === 0;
            $isYesterday = $dayOffset === 1;
            
            $this->command?->info("  → {$day->format('Y-m-d')} (" . $this->dayLabel($dayOffset) . ")");

            foreach ($sales as $salesUser) {
                // Area untuk sales ini
                $areaId = $salesUser->area_id ?? $outletsByArea->keys()->first();
                $areaOutlets = $outletsByArea->get($areaId);
                
                if ($areaOutlets->isEmpty()) {
                    continue;
                }

                // Buat daily tasks
                $outlets = $areaOutlets->random(min(self::TASKS_PER_SALES_PER_DAY, $areaOutlets->count()));
                
                foreach ($outlets as $index => $outlet) {
                    $sequence = $index + 1;
                    $startTime = $day->setTime(8, 30)->addMinutes($index * 60);
                    
                    // Tentukan status task berdasarkan hari dan sequence
                    [$status, $taskData] = $this->generateTaskStatus($day, $isToday, $isYesterday, $sequence, $startTime);
                    
                    $task = DailyTask::create([
                        'task_date' => $day->toDateString(),
                        'sales_id' => $salesUser->id,
                        'outlet_id' => $outlet->id,
                        'area_id' => $outlet->area_id,
                        'asm_id' => $salesUser->asm_id,
                        'sequence' => $sequence,
                        'status' => $status,
                        'notes' => $this->randomNote(),
                        'created_by' => $salesUser->asm_id,
                        'checked_in_at' => $taskData['checked_in_at']?->utc(),
                        'completed_at' => $taskData['completed_at']?->utc(),
                        'cancelled_reason' => $taskData['cancelled_reason'],
                    ]);
                    
                    $tasksCreated++;

                    // Buat visit jika task selesai
                    if ($status === DailyTaskStatus::Selesai->value && $taskData['checked_in_at'] && $taskData['completed_at']) {
                        $visit = $this->createVisit($task, $outlet, $salesUser, $taskData['checked_in_at'], $taskData['completed_at']);
                        $visitsCreated++;
                    }
                }

                // Buat unplanned visit (kunjungan di luar jadwal)
                if (!$isToday && random_int(1, 100) <= 70) { // 70% chance per sales per hari
                    $unplannedOutlet = $areaOutlets->random();
                    $unplannedTime = $day->setTime(random_int(14, 17), random_int(0, 59));
                    
                    $this->createUnplannedVisit($unplannedOutlet, $salesUser, $unplannedTime);
                    $unplannedCreated++;
                }
            }
        }

        $this->command?->info("✓ Selesai!");
        $this->command?->info("  - {$tasksCreated} daily tasks");
        $this->command?->info("  - {$visitsCreated} kunjungan (task)");
        $this->command?->info("  - {$unplannedCreated} kunjungan di luar jadwal");
        $this->command?->info("Total: " . ($tasksCreated + $unplannedCreated) . " item di Task History");
    }

    /**
     * Generate status dan data task berdasarkan context
     */
    private function generateTaskStatus(CarbonImmutable $day, bool $isToday, bool $isYesterday, int $sequence, CarbonImmutable $startTime): array
    {
        $now = CarbonImmutable::now(self::TZ);
        
        // Hari ini: mix status
        if ($isToday) {
            if ($sequence === 1) {
                // Task pertama: selesai
                $checkedIn = $startTime;
                $completed = $checkedIn->addMinutes(random_int(15, 30));
                return [DailyTaskStatus::Selesai->value, [
                    'checked_in_at' => $checkedIn,
                    'completed_at' => $completed,
                    'cancelled_reason' => null,
                ]];
            } elseif ($sequence === 2 && $now->greaterThan($startTime)) {
                // Task kedua: sedang berjalan (jika waktunya sudah lewat)
                return [DailyTaskStatus::Berjalan->value, [
                    'checked_in_at' => $startTime,
                    'completed_at' => null,
                    'cancelled_reason' => null,
                ]];
            } else {
                // Task sisanya: masih dijadwalkan
                return [DailyTaskStatus::Dijadwalkan->value, [
                    'checked_in_at' => null,
                    'completed_at' => null,
                    'cancelled_reason' => null,
                ]];
            }
        }
        
        // Kemarin atau lebih lama
        $rand = random_int(1, 100);
        
        if ($rand <= 70) {
            // 70% selesai
            $checkedIn = $startTime;
            $completed = $checkedIn->addMinutes(random_int(15, 45));
            return [DailyTaskStatus::Selesai->value, [
                'checked_in_at' => $checkedIn,
                'completed_at' => $completed,
                'cancelled_reason' => null,
            ]];
        } elseif ($rand <= 85) {
            // 15% terlewat (tidak dikunjungi)
            return [DailyTaskStatus::Dijadwalkan->value, [
                'checked_in_at' => null,
                'completed_at' => null,
                'cancelled_reason' => null,
            ]];
        } else {
            // 15% dibatalkan
            $reasons = [
                'Toko tutup sementara',
                'Outlet tidak bisa dihubungi',
                'Pemilik tidak ada',
                'Kendala cuaca',
                'Prioritas task lain',
            ];
            return [DailyTaskStatus::Dibatalkan->value, [
                'checked_in_at' => null,
                'completed_at' => null,
                'cancelled_reason' => $reasons[array_rand($reasons)],
            ]];
        }
    }

    /**
     * Create visit untuk completed task
     */
    private function createVisit(DailyTask $task, Outlet $outlet, User $salesUser, CarbonImmutable $checkedIn, CarbonImmutable $completed): Visit
    {
        $results = [
            VisitResult::AdaOrder->value => 60,         // 60% order
            VisitResult::TidakOrder->value => 25,       // 25% reject
            VisitResult::PemilikTidakAda->value => 10,  // 10% owner tidak ada
            VisitResult::TokoTutup->value => 5,         // 5% toko tutup
        ];
        
        $rand = random_int(1, 100);
        $cumulative = 0;
        $result = VisitResult::AdaOrder->value;
        
        foreach ($results as $res => $percentage) {
            $cumulative += $percentage;
            if ($rand <= $cumulative) {
                $result = $res;
                break;
            }
        }

        return Visit::create([
            'daily_task_id' => $task->id,
            'user_id' => $salesUser->id,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'check_in_at' => $checkedIn->utc(),
            'check_out_at' => $completed->utc(),
            'status' => VisitStatus::Selesai->value,
            'result' => $result,
            'notes' => $this->randomVisitNote($result),
            'check_in_latitude' => $outlet->latitude ?? -7.2575 + (random_int(-100, 100) / 1000), // Default Jakarta area if null
            'check_in_longitude' => $outlet->longitude ?? 112.7521 + (random_int(-100, 100) / 1000),
            'check_in_accuracy' => random_int(5, 20), // 5-20 meter accuracy
            'check_in_distance' => random_int(5, 50), // 5-50 meter
            'check_in_photo_path' => 'visits/demo_' . uniqid() . '.jpg', // Dummy photo path
        ]);
    }

    /**
     * Create unplanned visit (kunjungan di luar jadwal)
     */
    private function createUnplannedVisit(Outlet $outlet, User $salesUser, CarbonImmutable $time): Visit
    {
        $duration = random_int(10, 30); // 10-30 menit
        $checkOut = $time->addMinutes($duration);
        
        $results = [
            VisitResult::AdaOrder->value,
            VisitResult::TidakOrder->value,
            VisitResult::PemilikTidakAda->value,
        ];
        $result = $results[array_rand($results)];

        return Visit::create([
            'daily_task_id' => null, // Kunjungan di luar jadwal
            'user_id' => $salesUser->id,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'check_in_at' => $time->utc(),
            'check_out_at' => $checkOut->utc(),
            'status' => VisitStatus::Selesai->value,
            'result' => $result,
            'notes' => 'Kunjungan spontan - ' . $this->randomVisitNote($result),
            'check_in_latitude' => $outlet->latitude ?? -7.2575 + (random_int(-100, 100) / 1000),
            'check_in_longitude' => $outlet->longitude ?? 112.7521 + (random_int(-100, 100) / 1000),
            'check_in_accuracy' => random_int(5, 20),
            'check_in_distance' => random_int(5, 50),
            'check_in_photo_path' => 'visits/demo_unplanned_' . uniqid() . '.jpg',
        ]);
    }

    /**
     * Random task note
     */
    private function randomNote(): ?string
    {
        $notes = [
            null,
            'Tawarkan promo bulan ini',
            'Cek stok produk utama',
            'Follow up order sebelumnya',
            'Survey kepuasan outlet',
            'Penawaran produk baru',
        ];
        
        return $notes[array_rand($notes)];
    }

    /**
     * Random visit note based on result
     */
    private function randomVisitNote(string $result): string
    {
        $notes = [
            VisitResult::AdaOrder->value => [
                'Order sesuai kebutuhan outlet',
                'Stok mencukupi, tambah order produk A',
                'Owner tertarik promo bundling',
                'Order rutin bulanan',
            ],
            VisitResult::TidakOrder->value => [
                'Stok masih banyak',
                'Belum butuh restock',
                'Menunggu promo berikutnya',
                'Budget terbatas bulan ini',
            ],
            VisitResult::PemilikTidakAda->value => [
                'Pemilik sedang keluar',
                'Dijaga karyawan, tidak bisa order',
                'Owner tidak bisa dihubungi',
            ],
            VisitResult::TokoTutup->value => [
                'Toko sedang tutup',
                'Libur hari ini',
            ],
        ];
        
        $options = $notes[$result] ?? ['Kunjungan berhasil'];
        return $options[array_rand($options)];
    }

    /**
     * Day label helper
     */
    private function dayLabel(int $offset): string
    {
        return match($offset) {
            0 => 'Hari ini',
            1 => 'Kemarin',
            default => $offset . ' hari lalu',
        };
    }

    /**
     * Ensure sales accounts exist
     */
    private function ensureSalesAccounts(array $areaIds): Collection
    {
        $existing = User::where('role', User::ROLE_SALES)
            ->operational()
            ->with('asm:id,name')
            ->orderBy('id')
            ->get();

        if ($existing->isEmpty()) {
            $asms = User::where('role', User::ROLE_ASM)->orderBy('id')->get();
            if ($asms->isEmpty()) {
                $this->command?->warn('Belum ada akun ASM. Tambahkan ASM dulu lewat menu Pengguna.');
                return collect();
            }

            $names = ['Andi Saputra', 'Bayu Pratama', 'Citra Lestari', 'Dimas Nugroho'];
            $this->command?->info("Membuat 4 akun sales contoh...");
            
            foreach ($names as $i => $name) {
                $areaId = $areaIds[$i % count($areaIds)];
                $asmId = AsmAreaRotation::query()
                    ->activeOn(AsmAreaRotation::today())
                    ->where('area_id', $areaId)
                    ->value('asm_id') ?? $asms[$i % $asms->count()]->id;

                User::updateOrCreate(['username' => 'sales.'.strtolower(strtok($name, ' '))], [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'role' => User::ROLE_SALES,
                    'asm_id' => $asmId,
                    'area_id' => $areaId,
                    'phone' => '0813'.str_pad((string) (55500000 + $i * 731), 8, '0', STR_PAD_LEFT),
                    'is_active' => true,
                    'approval_status' => User::APPROVAL_APPROVED,
                    'approved_at' => now(),
                    'joined_at' => now()->subMonths(3)->toDateString(),
                    'position' => User::DEFAULT_POSITIONS[User::ROLE_SALES],
                    'created_by' => $asmId,
                ]);
            }
            
            $this->command?->info('✓ 4 akun sales dibuat (password: password)');
            $existing = User::where('role', User::ROLE_SALES)->operational()->orderBy('id')->get();
        }

        return $existing;
    }

    /**
     * Cleanup old seeded data
     */
    private function cleanupOldData(Collection $sales): void
    {
        $salesIds = $sales->pluck('id')->all();
        
        // Hapus visits lama (dari seeder, bukan manual)
        DB::table('visits')
            ->whereIn('user_id', $salesIds)
            ->where('created_at', '>=', now()->subDays(self::DAYS_BACK + 1))
            ->delete();
        
        // Hapus daily tasks lama
        DB::table('daily_tasks')
            ->whereIn('sales_id', $salesIds)
            ->where('task_date', '>=', now()->subDays(self::DAYS_BACK)->toDateString())
            ->delete();
    }
}
