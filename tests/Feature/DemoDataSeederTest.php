<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DemoDataSeeder: data testing bersama bisa dimuat di database kosong, akun bisa login dengan
 * "password", data sensitif berupa dummy terenkripsi APP_KEY lokal, dan aman dijalankan ulang.
 */
class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_loads_shared_test_data(): void
    {
        $this->seed(DemoDataSeeder::class);

        $data = require database_path('seeders/data/demo_data.php');
        foreach ($data['tables'] as $table => $rows) {
            $this->assertSame(count($rows), DB::table($table)->count(), "Jumlah baris {$table}");
        }

        $this->assertSame(['asm', 'logistik', 'master', 'sales', 'sales1'], User::query()->orderBy('username')->pluck('username')->all());
    }

    public function test_accounts_use_dummy_credentials_and_contacts(): void
    {
        $this->seed(DemoDataSeeder::class);

        $sales = User::query()->where('username', 'sales')->firstOrFail();
        $this->assertSame('sales@contoh.test', $sales->email);
        $this->assertStringStartsWith('0812000000', $sales->phone);
        $this->assertSame('3516000000000007', $sales->nik); // terenkripsi APP_KEY lokal, bisa dibuka
        $this->assertSame(User::hashNik('3516000000000007'), $sales->nik_hash);
        $this->assertNull($sales->last_login_ip);

        $this->post('/login', ['username' => 'master', 'password' => 'password'])
            ->assertRedirect(route('master.dashboard', absolute: false));
    }

    public function test_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(5, User::query()->count());
        $this->assertSame(6, DB::table('outlets')->count());
    }

    public function test_master_dashboard_opens_with_seeded_data(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->actingAs(User::query()->where('username', 'master')->firstOrFail())
            ->get(route('master.dashboard'))
            ->assertOk();
    }
}
