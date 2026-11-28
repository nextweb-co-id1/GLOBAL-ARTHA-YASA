<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Database\Seeders\ApprovalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_warns_without_asm_or_logistik(): void
    {
        User::factory()->asm()->create();

        $this->artisan('db:seed', ['--class' => ApprovalDemoSeeder::class])
            ->expectsOutputToContain('ASM dan satu akun Logistik')
            ->assertExitCode(0);

        $this->assertSame(0, Product::count());
    }

    public function test_seeds_pending_items_idempotently(): void
    {
        $asm = User::factory()->asm()->create();
        $logistik = User::factory()->logistik()->create();

        $this->seed(ApprovalDemoSeeder::class);
        $this->seed(ApprovalDemoSeeder::class);

        $sales = User::where('role', 'sales')->where('approval_status', 'pending')->get();
        $this->assertCount(3, $sales);
        $this->assertTrue($sales->every(fn (User $u) => $u->created_by === $asm->id && filled($u->nik) && filled($u->phone)));
        $this->assertSame(3, Product::where('approval_status', 'pending')->where('created_by', $logistik->id)->count());
        $this->assertSame(2, LeaveRequest::where('status', 'pending')->where('user_id', $asm->id)->count());
        $this->assertSame(
            ['sales_account' => 3, 'product_sku' => 3, 'asm_leave' => 2, 'stock_input' => 0, 'stock_edit' => 0, 'outlet_change' => 0, 'product_change' => 0],
            app(ApprovalInboxService::class)->pendingCounts(),
        );
    }
}
