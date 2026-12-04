<?php

namespace Tests\Feature\Master;

use App\Enums\AttendanceStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Halaman Absensi Pengguna (master). "Hari ini" = Jumat 20 Nov 2026 10:00 WIB.
 */
class AttendancePageTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private Area $kota;

    private Area $sooko;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));
        config(['attendance.start_time' => '08:00', 'attendance.late_tolerance_minutes' => 0, 'attendance.work_days' => [1, 2, 3, 4, 5, 6]]);

        $this->master = User::factory()->master()->create();
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function page(array $query = [])
    {
        return $this->actingAs($this->master)->get(route('master.attendances.index', $query))->assertOk();
    }

    private function sales(string $name, ?Area $area = null): User
    {
        return User::factory()->create(['name' => $name, 'area_id' => ($area ?? $this->kota)->id]);
    }

    private function attend(User $user, string $date, ?string $in = '07:45', ?string $out = '17:00', array $extra = []): Attendance
    {
        return Attendance::factory()->for($user)->on($date, $in, $out)->create($extra);
    }

    /** @return array<string, string> nama => status (urutan tampil) */
    private function dailyStatuses(array $query = []): array
    {
        return $this->page($query)->viewData('daily')['rows']
            ->mapWithKeys(fn ($r) => [$r['user']->name => $r['status']->value])->all();
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_master_can_open_page(): void
    {
        $this->sales('Andi');
        $this->attend(User::first(), '2026-11-19');

        $this->page()
            ->assertSee('Absensi Pengguna')
            ->assertSee('Pantau kehadiran ASM dan Sales di semua area.')
            ->assertSee('Jumat, 20 November 2026')
            ->assertSee('Belum absen')
            ->assertSee('Menampilkan')
            ->assertSee('pengguna');

        $this->page(['tampilan' => 'bulanan'])
            ->assertSee('Rekap November 2026')
            ->assertSee('Rata-rata kehadiran');
    }

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->state(['role' => $role, 'asm_id' => null])->create();

        $this->actingAs($user)->get(route('master.attendances.index'))->assertForbidden();
    }

    public function test_empty_state(): void
    {
        $this->sales('Andi');

        $this->page()
            ->assertSee('Belum ada data absensi.')
            ->assertSee('Absensi diisi oleh ASM dan Sales lewat aplikasi.');
    }

    // ---------------------------------------------------------------------
    // Pengguna yang dihitung
    // ---------------------------------------------------------------------

    public function test_only_operational_asm_and_sales_are_counted(): void
    {
        $this->sales('Andi');
        User::factory()->asm()->create(['name' => 'Asmara', 'area_id' => $this->kota->id]);
        User::factory()->create(['name' => 'Nonaktif', 'is_active' => false]);
        User::factory()->pending()->create(['name' => 'Menunggu']);
        User::factory()->create(['name' => 'Dihapus'])->delete();
        User::factory()->logistik()->create(['name' => 'Gudang']);
        $this->attend(User::where('name', 'Andi')->first(), '2026-11-19');

        $this->assertEqualsCanonicalizing(['Andi', 'Asmara'], array_keys($this->dailyStatuses()));
    }

    // ---------------------------------------------------------------------
    // Harian
    // ---------------------------------------------------------------------

    public function test_daily_statuses_stats_and_order(): void
    {
        $hadir = $this->sales('Budi');
        $telat = $this->sales('Citra');
        $absen = $this->sales('Dedi');
        $sakit = $this->sales('Eka');
        $zaki = $this->sales('Zaki');

        $this->attend($hadir, '2026-11-19', '07:40', '16:55', [
            'check_in_latitude' => -7.47, 'check_in_longitude' => 112.43, 'notes' => 'Mampir gudang.',
        ]);
        $this->attend($telat, '2026-11-19', '08:20', '17:00');
        $this->attend($zaki, '2026-11-19', '07:50', null);
        LeaveRequest::factory()->for($sakit)->type('sakit')->approved()->between('2026-11-18', '2026-11-19')->create(['reason' => 'Demam tinggi.']);
        LeaveRequest::factory()->for($absen)->type('izin')->between('2026-11-19')->create(); // pending: tetap tidak hadir

        $response = $this->page(['tanggal' => '2026-11-19']);
        $daily = $response->viewData('daily');

        // Urutan: tidak hadir, terlambat, lainnya (urut nama).
        $this->assertSame(
            ['Dedi' => 'tidak_hadir', 'Citra' => 'terlambat', 'Budi' => 'hadir', 'Eka' => 'sakit', 'Zaki' => 'hadir'],
            $daily['rows']->mapWithKeys(fn ($r) => [$r['user']->name => $r['status']->value])->all(),
        );
        $this->assertSame(['present' => 3, 'late' => 1, 'leave' => 1, 'absent' => 1, 'pending' => 0, 'total' => 5, 'percent' => 60], $daily['stats']);

        $response->assertSee('Tidak hadir')
            ->assertSee('1 terlambat')
            ->assertSee('60% hadir')
            ->assertSee('07.40')
            ->assertSee('9 j 15 m')
            ->assertSee('https://www.google.com/maps?q=-7.47,112.43', false)
            ->assertSee('Demam tinggi.')
            ->assertSee('Mampir gudang.')
            ->assertDontSee('Belum absen');
    }

    public function test_today_shows_not_yet_card(): void
    {
        $a = $this->sales('Andi');
        $this->sales('Budi');
        $this->attend($a, '2026-11-20', '07:30', null);

        $daily = $this->page()->viewData('daily');

        $this->assertSame(1, $daily['stats']['pending']);
        $this->assertSame(0, $daily['stats']['absent']);
        $this->assertSame(['Budi' => 'belum_absen', 'Andi' => 'hadir'], $this->dailyStatuses());
        $this->page()->assertSee('Belum absen')->assertSee('50% hadir');
    }

    public function test_holiday_notice(): void
    {
        $this->attend($this->sales('Andi'), '2026-11-19');

        $this->page(['tanggal' => '2026-11-22'])
            ->assertSee('Tanggal ini bukan hari kerja.')
            ->assertSee('Libur');

        Carbon::setTestNow(Carbon::parse('2026-11-22 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22 10:00:00', self::TZ));
        $this->page()->assertSee('Hari ini bukan hari kerja.');
    }

    public function test_date_navigation_links(): void
    {
        $this->attend($this->sales('Andi'), '2026-11-19');

        $response = $this->page(['tanggal' => '2026-11-19', 'role' => 'sales']);
        
        $response->assertSee('tanggal=2026-11-18', false) // Link prev day
            ->assertSee('role=sales', false); // Filter sales preserved
        
        // Date should be shown in Indonesian format
        $this->assertTrue(
            str_contains($response->getContent(), '19 Nov 2026') || 
            str_contains($response->getContent(), '19 November 2026'),
            'Date 19 Nov/November 2026 not found in response'
        );
    }

    public function test_photo_dialog_link(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->image('masuk.jpg')->store(Attendance::PHOTO_DIR, 'public');
        $andi = $this->sales('Andi');
        $this->attend($andi, '2026-11-19', extra: ['check_in_photo_path' => $path]);
        $this->attend($this->sales('Budi'), '2026-11-19');

        $response = $this->page(['tanggal' => '2026-11-19']);
        $response->assertSee('Lihat foto absen Andi')
            ->assertDontSee('Lihat foto absen Budi')
            ->assertSee("ask('photos'", false)
            ->assertSee('aria-labelledby="attendance-dialog-title"', false)
            ->assertDontSee('open-modal', false);
        $this->assertSame(['in' => Storage::disk('public')->url($path)], $response->viewData('daily')['rows']->firstWhere('user.name', 'Andi')['photos']);
    }

    // ---------------------------------------------------------------------
    // Filter
    // ---------------------------------------------------------------------

    public function test_area_role_date_and_search_filters(): void
    {
        $andi = $this->sales('Andi');
        $budi = $this->sales('Budi', $this->sooko);
        $asm = User::factory()->asm()->create(['name' => 'Asmara', 'username' => 'asmara', 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $this->sooko->id, 'start_date' => '2026-11-01']);
        $this->attend($andi, '2026-11-19');
        $this->attend($budi, '2026-11-18');

        $this->assertSame(['Andi'], array_keys($this->dailyStatuses(['area' => $this->kota->id])));
        $this->assertEqualsCanonicalizing(['Budi', 'Asmara'], array_keys($this->dailyStatuses(['area' => $this->sooko->id])));
        $this->assertSame(['Asmara'], array_keys($this->dailyStatuses(['role' => 'asm'])));
        $this->assertEqualsCanonicalizing(['Andi', 'Budi'], array_keys($this->dailyStatuses(['role' => 'sales'])));

        // ASM tanpa area akun memakai area rotasi.
        $this->assertSame('Sooko', $this->page()->viewData('daily')['rows']->firstWhere('user.name', 'Asmara')['area']);

        // Tanggal.
        $this->assertSame('hadir', $this->dailyStatuses(['tanggal' => '2026-11-19'])['Andi']);
        $this->assertSame('tidak_hadir', $this->dailyStatuses(['tanggal' => '2026-11-18'])['Andi']);
        $this->assertSame('hadir', $this->dailyStatuses(['tanggal' => '2026-11-18'])['Budi']);

        // Cari: hanya mengubah daftar, statistik tetap.
        $response = $this->page(['q' => '@asmara']);
        $this->assertSame(['Asmara'], $response->viewData('daily')['rows']->pluck('user.name')->all());
        $this->assertSame(3, $response->viewData('daily')['stats']['total']);
        $response->assertSee('pengguna')->assertSee('Hapus filter');

        // Nilai tidak valid diabaikan.
        $this->assertCount(3, $this->dailyStatuses(['area' => 999, 'role' => 'master', 'tanggal' => '2026-02-31']));
    }

    // ---------------------------------------------------------------------
    // Rekap bulanan
    // ---------------------------------------------------------------------

    public function test_monthly_recap_table(): void
    {
        $rajin = $this->sales('Rajin');
        $jarang = $this->sales('Jarang');

        // Nov 2026 s.d. 20 Nov: 17 hari kerja; hari ini belum absen -> 16 dihitung.
        $workDays = collect(range(1, 19))
            ->map(fn ($d) => sprintf('2026-11-%02d', $d))
            ->reject(fn ($d) => in_array($d, ['2026-11-01', '2026-11-08', '2026-11-15'], true))
            ->values();
        foreach ($workDays as $i => $date) {
            $this->attend($rajin, $date, $i === 0 ? '08:15' : '07:45');
            if ($i < 8) {
                $this->attend($jarang, $date);
            }
        }
        LeaveRequest::factory()->for($jarang)->type('cuti')->approved()->between('2026-11-16', '2026-11-17')->create();

        $response = $this->page(['tampilan' => 'bulanan']);
        $monthly = $response->viewData('monthly');
        $rows = $monthly['rows']->keyBy('user.name');

        // Urut dari kehadiran terendah.
        $this->assertSame(['Jarang', 'Rajin'], $monthly['rows']->pluck('user.name')->all());

        $this->assertSame([16, 16, 1, 100], [$rows['Rajin']['work_days'], $rows['Rajin']['present'], $rows['Rajin']['late'], $rows['Rajin']['percent']]);
        $this->assertSame([16, 8, 2, 6, 50], [$rows['Jarang']['work_days'], $rows['Jarang']['present'], $rows['Jarang']['cuti'], $rows['Jarang']['absent'], $rows['Jarang']['percent']]);

        $this->assertSame(['work_days' => 32, 'present' => 24, 'late' => 1, 'izin' => 0, 'sakit' => 0, 'cuti' => 2, 'absent' => 6, 'percent' => 75], $monthly['totals']);

        $response->assertSee('75%')
            ->assertSee('Dari 32 hari kerja')
            ->assertSee('Total / rata-rata')
            ->assertSee("ask('days'") // dirender lewat {{ }}: kutip di-escape, dibaca normal oleh browser
            ->assertDontSee('open-modal', false);
    }

    public function test_monthly_percent_colors(): void
    {
        $a = $this->sales('A');
        foreach (['2026-10-01', '2026-10-02'] as $date) {
            $this->attend($a, $date);
        }

        $response = $this->page(['tampilan' => 'bulanan', 'bulan' => '2026-10']);
        $this->assertSame(27, $response->viewData('monthly')['rows']->first()['work_days']);
        $this->assertSame(7, $response->viewData('monthly')['rows']->first()['percent']);
        $response->assertSee('Rekap Oktober 2026')->assertSee('text-red-700', false);
    }

    public function test_monthly_filters_by_area_and_role(): void
    {
        $andi = $this->sales('Andi');
        $this->sales('Budi', $this->sooko);
        User::factory()->asm()->create(['name' => 'Asmara', 'area_id' => $this->kota->id]);
        $this->attend($andi, '2026-11-19');

        $names = fn (array $q) => $this->page(['tampilan' => 'bulanan'] + $q)->viewData('monthly')['rows']->pluck('user.name')->sort()->values()->all();

        $this->assertSame(['Andi', 'Asmara'], $names(['area' => $this->kota->id]));
        $this->assertSame(['Andi'], $names(['area' => $this->kota->id, 'role' => 'sales']));
        $this->assertSame(['Budi'], $names(['area' => $this->sooko->id]));
    }

    // ---------------------------------------------------------------------
    // Query
    // ---------------------------------------------------------------------

    private function countQueries(array $query): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->master)->get(route('master.attendances.index', $query))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function views(): array
    {
        return ['harian' => [['tanggal' => '2026-11-19']], 'bulanan' => [['tampilan' => 'bulanan']]];
    }

    #[DataProvider('views')]
    public function test_query_count_does_not_grow_with_users(array $query): void
    {
        $seed = function (int $n) {
            for ($i = 0; $i < $n; $i++) {
                $area = Area::factory()->create();
                $sales = $this->sales('Sales '.uniqid(), $area);
                $asm = User::factory()->asm()->create(['area_id' => null]);
                AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $area->id, 'start_date' => '2026-11-01']);
                $this->attend($sales, '2026-11-19', extra: ['area_id' => $area->id]);
                $this->attend($asm, '2026-11-18');
                LeaveRequest::factory()->for($asm)->approved()->between('2026-11-19')->create();
            }
        };

        $seed(1);
        $this->countQueries($query); // pemanasan (cache pengaturan aplikasi)
        $few = $this->countQueries($query);

        $seed(5);
        $this->assertSame($few, $this->countQueries($query));
    }
}
