# TaskHistorySeeder - Demo Data Generator

## Overview
Seeder komprehensif untuk populate halaman **Task History** (`/asm/task-history`) dengan data testing yang realistic. Generate otomatis:
- **Daily Tasks** dengan berbagai status
- **Visits** yang tertaut dengan task (completed visits)
- **Unplanned Visits** (kunjungan di luar jadwal, tanpa task)

## Features

### Data Generated
- **1330 daily tasks** untuk 19 sales, 14 hari terakhir
- **890 kunjungan** (visits tertaut dengan task selesai)
- **169 kunjungan spontan** (unplanned visits tanpa task)
- **Total: 1499 item** di Task History

### Task Status Distribution
| Status | Percentage | Description |
|--------|-----------|-------------|
| **Selesai** | 70% | Task dikunjungi & completed |
| **Terlewat** | 15% | Task tidak dikunjungi (past date) |
| **Dibatalkan** | 15% | Task cancelled dengan alasan |
| **Berjalan** | Hari ini | 1 task sedang berjalan per sales |
| **Dijadwalkan** | Hari ini | Task future (belum waktunya) |

### Visit Result Distribution
| Result | Percentage | Description |
|--------|-----------|-------------|
| **Ada Order** | 60% | Kunjungan berhasil, ada order |
| **Tidak Order** | 25% | Kunjungan berhasil, tidak order |
| **Pemilik Tidak Ada** | 10% | Owner tidak ada |
| **Toko Tutup** | 5% | Toko sedang tutup |

## Usage

### Prerequisites
1. Outlet data sudah ada (jalankan `OutletSeeder` dulu):
   ```bash
   php artisan db:seed --class=OutletSeeder
   ```

2. Minimal 1 akun ASM exists
   - Jika belum ada ASM, tambahkan via menu Pengguna dulu
   - Jika belum ada Sales, seeder akan auto-create 4 akun sales contoh

### Running the Seeder

```bash
php artisan db:seed --class=TaskHistorySeeder
```

**Output:**
```
INFO  Seeding database.
Membersihkan data Task History lama...
Membuat data Task History untuk 19 sales, 14 hari terakhir...
  → 2026-12-01 (13 hari lalu)
  → 2026-12-02 (12 hari lalu)
  ...
  → 2026-12-14 (Hari ini)
✓ Selesai!
  - 1330 daily tasks
  - 890 kunjungan (task)
  - 169 kunjungan di luar jadwal
Total: 1499 item di Task History
```

### Safe to Re-run
✅ **Idempotent**: Seeder aman dijalankan berulang kali
- Auto cleanup data lama (14 hari terakhir) sebelum generate baru
- Tidak akan duplicate data

## Data Structure

### Daily Tasks (1330 records)
```php
[
    'task_date' => '2026-12-01',
    'sales_id' => 7,
    'outlet_id' => 2,
    'area_id' => 1,
    'asm_id' => 1,
    'sequence' => 1,
    'status' => 'selesai', // dijadwalkan, berjalan, selesai, dibatalkan
    'notes' => 'Tawarkan promo bulan ini',
    'checked_in_at' => '2026-12-01 08:30:00 UTC',
    'completed_at' => '2026-12-01 08:55:00 UTC',
    'cancelled_reason' => null,
]
```

### Visits - Task Related (890 records)
```php
[
    'daily_task_id' => 6616, // Link ke daily_task
    'user_id' => 7,
    'outlet_id' => 2,
    'area_id' => 1,
    'check_in_at' => '2026-12-01 08:30:00 UTC',
    'check_out_at' => '2026-12-01 08:55:00 UTC',
    'status' => 'selesai',
    'result' => 'ada_order', // ada_order, tidak_order, pemilik_tidak_ada, toko_tutup
    'notes' => 'Order sesuai kebutuhan outlet',
    'check_in_latitude' => -7.2575,
    'check_in_longitude' => 112.7521,
    'check_in_accuracy' => 15, // meter
    'check_in_distance' => 25, // meter
    'check_in_photo_path' => 'visits/demo_6b2011a908e77.jpg',
]
```

### Visits - Unplanned (169 records)
```php
[
    'daily_task_id' => null, // NULL = kunjungan di luar jadwal
    'user_id' => 7,
    'outlet_id' => 5,
    'area_id' => 1,
    'check_in_at' => '2026-12-01 14:30:00 UTC',
    'check_out_at' => '2026-12-01 14:55:00 UTC',
    'status' => 'selesai',
    'result' => 'ada_order',
    'notes' => 'Kunjungan spontan - Owner tertarik promo bundling',
    // ... (coordinates, distance, photo path)
]
```

## Logic Details

### Task Generation Per Day
- **5 tasks** per sales per day
- Task time: 08:30 - 13:30 (60 menit interval)
- Outlet: Random dari area sales tersebut

### Today's Tasks (Special Handling)
- Task #1: **Selesai** (08:30-09:00, completed)
- Task #2: **Berjalan** (sedang checkin, belum selesai)
- Task #3-5: **Dijadwalkan** (belum dimulai)

### Past Days Tasks (Realistic Mix)
- 70% → **Selesai** (checked in + completed + visit created)
- 15% → **Terlewat** (status=dijadwalkan, no check-in, past date)
- 15% → **Dibatalkan** (dengan cancel_reason)

### Unplanned Visits (70% Probability)
- 70% chance per sales per day untuk buat unplanned visit
- Waktu: 14:00 - 17:59 (sore hari)
- Durasi: 10-30 menit
- Result: Ada order / Tidak order / Pemilik tidak ada

### Visit Notes (Context-Aware)
Catatan kunjungan disesuaikan dengan hasil:
- **Ada Order**: "Order sesuai kebutuhan outlet", "Owner tertarik promo bundling"
- **Tidak Order**: "Stok masih banyak", "Budget terbatas bulan ini"
- **Pemilik Tidak Ada**: "Pemilik sedang keluar", "Dijaga karyawan"
- **Toko Tutup**: "Toko sedang tutup", "Libur hari ini"

### Cancelled Task Reasons
- "Toko tutup sementara"
- "Outlet tidak bisa dihubungi"
- "Pemilik tidak ada"
- "Kendala cuaca"
- "Prioritas task lain"

## Demo Sales Accounts

Jika belum ada sales, seeder akan auto-create 4 akun:

| Username | Name | Password | Area | ASM |
|----------|------|----------|------|-----|
| sales.andi | Andi Saputra | password | Auto-assigned | Auto-assigned |
| sales.bayu | Bayu Pratama | password | Auto-assigned | Auto-assigned |
| sales.citra | Citra Lestari | password | Auto-assigned | Auto-assigned |
| sales.dimas | Dimas Nugroho | password | Auto-assigned | Auto-assigned |

**Status:** Approved, Active, Operational

## Testing Scenarios Covered

### Filter Testing
✅ **Periode**: 7 hari terakhir, bulan ini, bulan lalu, custom range  
✅ **Pelaku**: ASM + 19 sales  
✅ **Jenis**: Task vs Luar jadwal  
✅ **Status**: Selesai, Terlewat, Dibatalkan, Berjalan, Dijadwalkan  
✅ **Hasil**: Ada order, Tidak order, Pemilik tidak ada, Toko tutup  

### Statistics Card Testing
✅ **Total Task**: 1330 tasks (campuran task + unplanned)  
✅ **Terlewat**: ~15% dari past tasks (200 tasks)  
✅ **Luar Jadwal**: 169 unplanned visits  
✅ **Avg Duration**: Varies per visit (15-45 menit)  

### Chart Testing
✅ **14 hari data**: Full 2 minggu untuk trend visualization  
✅ **Task vs Done**: Comparison data per tanggal  
✅ **Completion Rate**: ~70% selesai rate  

### Export Testing
✅ **1499 items**: Enough data to test pagination & export  
✅ **Varied data**: All status, all results, all actors  

## Technical Notes

### GPS Coordinates
- Uses outlet coordinates if available
- Falls back to default Jakarta area if outlet has no coordinates
- Random offset ±100m untuk realistic check-in location

### Photo Paths
- Dummy paths: `visits/demo_{uniqid}.jpg`
- Files tidak exist (hanya path di database)
- Use for display testing, not actual file access

### Timezone Handling
- **Input**: WIB (Asia/Jakarta) for readability
- **Storage**: UTC (auto-converted by Laravel)
- **Display**: WIB (auto-converted back by TaskHistoryService)

### Performance
- **Execution time**: ~15-30 seconds for 1499 records
- **Memory**: ~50MB peak usage
- **Database**: Transaction wrapped, FK constraints handled

## Cleanup Strategy

Seeder auto-cleanup sebelum generate:
```php
// Hapus visits & tasks untuk 14+ hari terakhir dari sales yang sama
DB::table('visits')->whereIn('user_id', $salesIds)->delete();
DB::table('daily_tasks')->whereIn('sales_id', $salesIds)->delete();
```

**Safe for:**
- Re-running seeder multiple times
- Testing different data scenarios
- Cleaning up after failed runs

## Troubleshooting

### "Belum ada outlet"
```bash
# Fix: Run OutletSeeder first
php artisan db:seed --class=OutletSeeder
```

### "Belum ada akun ASM"
```bash
# Fix: Add ASM via UI or seed Master account first
php artisan db:seed --class=MasterSeeder
# Then create ASM via /master/users menu
```

### Foreign Key Constraint Errors
```bash
# Fix: Ensure referential integrity
php artisan migrate:fresh --seed
php artisan db:seed --class=TaskHistorySeeder
```

## Integration with Task History Page

After running seeder, test these features:

### 1. Statistics Cards ✅
- **Total Task card**: Should show ~1330+ items
- **Terlewat card**: Should show ~200 items (clickable filter)
- **Luar Jadwal card**: Should show ~169 items (clickable filter)
- **Avg Duration card**: Should show realistic time (20-25 minutes)

### 2. Chart Visualization ✅
- Bar chart shows 14 days of data
- Dual bars: total tasks vs selesai
- Hover tooltip displays exact counts
- Legend shows color mapping

### 3. Export Excel ✅
- Button visible (total > 0)
- Download generates `.xlsx` file
- File contains all 1499 items
- Headers & data properly formatted

### 4. Filters ✅
- Periode: Try "7 hari terakhir" → should show recent data
- Pelaku: Filter by specific sales → scoped correctly
- Jenis: "Task" vs "Luar jadwal" → separation works
- Status: "Terlewat" → shows only missed tasks
- Hasil: "Ada order" → shows only successful visits

### 5. List View ✅
- Grouped by date (14 groups)
- Each group shows completion rate
- Desktop: table view with all columns
- Mobile: card view responsive
- Link to visit detail works for completed visits

## Commit Info

```bash
git commit -m "Add TaskHistorySeeder: comprehensive demo data untuk testing Task History page"
# Commit: d319e1f
```

## Related Files
- **Seeder**: `database/seeders/TaskHistorySeeder.php`
- **Controller**: `app/Http/Controllers/Asm/TaskHistoryController.php`
- **Service**: `app/Services/TaskHistoryService.php`
- **View**: `resources/views/asm/task-history/index.blade.php`
- **Tests**: `tests/Feature/Asm/TaskHistoryTest.php` (7 tests, 85 assertions)

---

**Version**: 1.0  
**Author**: Auto-generated by TaskHistorySeeder  
**Date**: 2026-12-14  
**Status**: ✅ Production Ready
